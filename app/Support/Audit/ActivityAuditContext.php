<?php

namespace App\Support\Audit;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Request-time project context in the existing impacts register; this is
 * metadata, not a database write or a reconstruction of historical events.
 * Never derive historical scope from a user's current project assignment.
 */
final class ActivityAuditContext
{
    public const TABLE = 'activity_audit_context';
    public const TYPE = 'request_context';

    public static function project(Request $request, $actor, mixed $requestedProject = null): ?int
    {
        if (!$actor instanceof User) return null;
        $own = self::positiveId($actor->project_id);
        $selected = self::positiveId($requestedProject
            ?? ($request->is('api/*') ? $request->input('project_id') : $request->cookie('selected_action')));

        // No request input can assign a non-superadmin to another project.
        if ($selected === null || $selected === $own) return $own;
        if (!$actor->hasRole('superadmin')) return null;

        return DB::table('projects')->where('id', $selected)->exists() ? $selected : null;
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /**
     * These global administration endpoints may modify another project or
     * global configuration. Keep their selected-project provenance for a
     * Super Admin's filters, but do not expose global changes to a project's
     * auditor. Other authenticated project-context operations retain the
     * same native project authorization used by the business route.
     */
    public static function globalRoute(?string $route): bool
    {
        // Head and party master definitions may be shared across projects;
        // never expose their global changes to a project-only audit reader.
        return in_array($route, ['erp-assistant.save','erp-assistant.admin.user-limits'], true)
            || (bool) preg_match('/^accounting\.(?:head|subhead)_(?:store|update|destroy)$/', $route ?? '')
            || (bool) preg_match('/^(?:user\.|role\.|permission\.|area\.|project\.zone\.|project\.(?:store|update|destroy|select_town)$|setting\.(?:store|update|destroy|employee-app-|service-integrations\.))/', $route ?? '');
    }

    public static function write(int $auditId, ?int $project, bool $global = false): void
    {
        if (!Schema::hasTable('activity_audit_impacts')) return;
        // Without trustworthy project identity, the metadata is explicitly
        // unknown. Do not assign it to a guessed project for authorization.
        if ($project === null && !$global) return;

        DB::table('activity_audit_impacts')->insert([
            'activity_audit_id' => $auditId,
            'table_name' => self::TABLE,
            'capture_type' => self::TYPE,
            'operation' => $global ? 'GLOBAL' : 'CONTEXT',
            'record_id' => $project === null ? null : (string) $project,
            'before_values' => null,
            'after_values' => null,
            'statement_count' => 0,
            'created_at' => now(),
        ]);
    }

    public static function query($query, string $alias = 'c')
    {
        return $query->from('activity_audit_impacts as '.$alias)
            ->where($alias.'.table_name', self::TABLE)
            ->where($alias.'.capture_type', self::TYPE)
            ->whereColumn($alias.'.activity_audit_id', 'a.id');
    }
}
