<?php

namespace App\Console\Commands;

use App\Support\Finance\FinanceActionPermission;
use App\Support\Finance\RolePermissionCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

final class AuditRolePermissionCoverage extends Command
{
    protected $signature = 'permissions:audit-coverage {--role= : Existing role name to inspect} {--guard=web : Role guard} {--list-roles : Show available role names for this guard}';
    protected $description = 'Read-only audit of existing role grants, finance permission definitions and obsolete voucher guards';

    public function handle(): int
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('role_has_permissions')) {
            $this->error('Role and permission tables are unavailable.');
            return self::FAILURE;
        }

        $guard = (string) $this->option('guard');
        $roleName = trim((string) $this->option('role'));
        if ($this->option('list-roles')) {
            $names = DB::table('roles')->where('guard_name', $guard)->orderBy('name')
                ->get(['id','name']);
            $this->table(['Role ID','Exact role name'], $names->map(fn ($row) => [
                $row->id, $row->name,
            ])->all());
        }
        $defined = DB::table('permissions')->where('guard_name', $guard)->pluck('name')->all();
        $known = array_fill_keys($defined, true);
        $modules = [];

        foreach (FinanceActionPermission::MODULES as $module) {
            $actions = RolePermissionCatalog::moduleActions($module);
            $missing = [];
            foreach ($actions as $action) {
                $name = FinanceActionPermission::name($module, $action);
                if (!isset($known[$name])) $missing[] = $action;
            }
            $modules[] = [$module, count($actions), count($missing) ? implode(', ', $missing) : 'OK'];
        }
        $this->info('Finance permission definitions, guard '.$guard);
        $this->table(['Module', 'Selectable actions', 'Missing database definitions'], $modules);

        // Cross-module audit: every explicit Spatie permission middleware
        // referenced in web routes must have a matching database definition.
        $routeSource = file_get_contents(base_path('routes/web.php')) ?: '';
        preg_match_all('/permission:([a-z][a-z0-9 _-]*(?:\\|[a-z][a-z0-9 _-]*)*)/i', $routeSource, $matches);
        $missingRouteGrants = [];
        foreach ($matches[1] as $pipeList) {
            foreach (explode('|', trim($pipeList)) as $permission) {
                $permission = trim($permission);
                if ($permission !== '' && !isset($known[$permission])) {
                    $missingRouteGrants[$permission] = true;
                }
            }
        }
        if ($missingRouteGrants) {
            $this->warn('Route permissions missing from database ('.$guard.'):');
            foreach (array_keys($missingRouteGrants) as $name) $this->line('  '.$name);
        } else {
            $this->info('All literal permission: middleware names found in web routes exist for this guard.');
        }

        if ($roleName !== '') {
            $role = Role::query()->where('guard_name', $guard)->get()
                ->first(fn ($item) => strcasecmp(trim((string)$item->name), $roleName) === 0);
            if (!$role) {
                $this->error('Role not found. Use --list-roles to see the exact saved role names.');
                return self::FAILURE;
            }
            // Audit exactly the same active pivot rows as Role Editor.
            $activeQuery = DB::table('role_has_permissions as rp')
                ->join('permissions as p','p.id','=','rp.permission_id')
                ->where('rp.role_id',$role->id)
                ->where('p.guard_name',$guard);
            if (Schema::hasColumn('role_has_permissions','deleted_at')) {
                $activeQuery->whereNull('rp.deleted_at');
            }
            $actual = array_fill_keys($activeQuery->pluck('p.name')->all(),true);
            $this->info('Assigned grants for role '.$roleName.' (direct role permissions; not user-specific overrides)');
            $scopeRows = [];
            foreach (FinanceActionPermission::MODULES as $module) {
                $actions = RolePermissionCatalog::moduleActions($module);
                $granted = array_values(array_filter($actions,
                    fn ($action) => isset($actual[FinanceActionPermission::name($module, $action)])));
                $scopeRows[] = [$module, count($granted).'/'.count($actions), implode(', ', $granted) ?: '—'];
            }
            $this->table(['Finance module', 'Granted', 'Allowed actions'], $scopeRows);

            $general = [];
            foreach (array_keys($actual) as $permission) {
                if (!str_starts_with($permission, 'finance ')) {
                    $module = RolePermissionCatalog::generalModule($permission);
                    $general[$module][] = $permission;
                }
            }
            ksort($general);
            $this->info('Other existing permissions granted to this role');
            $this->table(['Module', 'Permissions'], array_map(
                fn ($module, $names) => [$module, implode(', ', $names)],
                array_keys($general), array_values($general)
            ));
        }

        // Highlight stale guards without granting legacy permission access.
        $root = base_path();
        $paths = ['routes/web.php'];
        foreach (['resources/views/admin', 'app/Http/Controllers'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $root.'/'.$folder, \FilesystemIterator::SKIP_DOTS
            ));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !preg_match('/\\.(?:php)$/', $file->getFilename())) continue;
                $paths[] = str_replace('\\\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
        $legacy = ['read voucher', 'create voucher', 'update voucher', 'delete voucher', 'print voucher'];
        $hits = [];
        $totalLegacyGuards = 0;
        foreach ($paths as $path) {
            $lines = file($root.'/'.$path) ?: [];
            foreach ($lines as $number => $line) {
                foreach ($legacy as $permission) {
                    if ((str_contains($line, "permission:".$permission)
                            || str_contains($line, "@can('".$permission."')")
                            || str_contains($line, "@cannot('".$permission."')")
                            || str_contains($line, "->can('".$permission."')"))
                       ) {
                        $totalLegacyGuards++;
                        if (count($hits) < 80) {
                            $hits[] = [$path.':'.($number + 1), $permission, trim($line)];
                        }
                    }
                }
            }
        }
        $this->info('Remaining direct dependencies on hidden legacy voucher permissions: '.$totalLegacyGuards
            .' across routes, admin views and controllers (first 80 shown)');
        if ($hits) $this->table(['Source', 'Legacy grant', 'Code'], $hits);
        else $this->line('No matching legacy voucher permission guards in scanned routes, admin views or controllers.');
        $this->warn('This is a read-only audit; verify route-level and browser behavior for each module. No permission data was changed.');

        return self::SUCCESS;
    }
}
