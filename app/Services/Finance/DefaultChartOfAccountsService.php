<?php

namespace App\Services\Finance;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Installs approved common master definitions and project-scoped mappings.
 * Uses existing five accounting tables; never posts ledger transactions.
 */
final class DefaultChartOfAccountsService
{
    public function installForProject(int $projectId, ?int $actorId = null): array
    {
        return $this->install($projectId, $actorId);
    }

    /** Seed shared definitions before any project exists; never create project mappings. */
    public function installMasters(?int $actorId = null): array
    {
        return $this->install(null, $actorId);
    }

    private function install(?int $projectId, ?int $actorId): array
    {
        return DB::transaction(function () use ($projectId, $actorId): array {
            $actorId ??= (int) DB::table('users')->orderBy('id')->value('id');
            if (!$actorId) throw new \RuntimeException('A valid ERP user is required to create account definitions.');
            if ($projectId !== null) {
                Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            }
            $categories = $this->installCategories();
            $stats = ['categories' => count($categories), 'heads' => 0, 'children' => 0, 'mappings' => 0];

            foreach ($this->definitions() as $definition) {
                $headName = trim((string) ($definition['head'] ?? $definition['name'] ?? ''));
                $category = trim((string) ($definition['category'] ?? ''));
                if ($headName === '' || !isset($categories[$category])) {
                    throw ValidationException::withMessages([
                        'chart' => "Invalid default account head or category: {$headName}",
                    ]);
                }

                $headCode = $this->defaultCode('head', $headName);
                $head = DB::table('head_accountings')->where('default_code', $headCode)->first()
                    ?? DB::table('head_accountings')->where('name', $headName)
                        ->whereNull('deleted_at')->orderBy('id')->first();
                if (!$head) {
                    $headId = DB::table('head_accountings')->insertGetId([
                        'name' => $headName, 'default_code' => $headCode, 'is_active' => 1,
                        'acct_type' => $categories[$category],
                        'create_by' => $actorId ?? 0,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $headId = (int) $head->id;
                    if ($head->default_code === null) {
                        DB::table('head_accountings')->where('id', $headId)
                            ->update(['default_code' => $headCode]);
                    }
                    if ((int) $head->is_active !== 1) {
                        // Do not silently reactivate a deliberately disabled account.
                        throw ValidationException::withMessages([
                            'chart' => "Required default Main Head is inactive: {$headName}",
                        ]);
                    }
                    if (!$head->acct_type) {
                        DB::table('head_accountings')->where('id', $headId)
                            ->update(['acct_type' => $categories[$category]]);
                    }
                }
                $stats['heads']++;

                // Project overrides remain untouched, including intentionally
                // pending/unassigned accounts: never overwrite user decisions.
                if ($projectId !== null) {
                    $existingType = DB::table('project_head_account_types')
                        ->where('project_id', $projectId)
                        ->where('head_accounting_id', $headId)->first();
                    if (!$existingType) {
                        DB::table('project_head_account_types')->insert([
                            'project_id' => $projectId,
                            'head_accounting_id' => $headId,
                            'account_type_id' => $categories[$category],
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }

                foreach (array_unique($definition['children'] ?? []) as $childName) {
                    $childName = trim((string) $childName);
                    if ($childName === '') continue; // PDF blank means no child.
                    $childCode = $this->defaultCode('child', $childName);
                    $child = DB::table('subhead_accountings')->where('default_code', $childCode)->first()
                        ?? DB::table('subhead_accountings')->where('name', $childName)
                            ->whereNull('deleted_at')->orderBy('id')->first();
                    if (!$child) {
                        $childId = DB::table('subhead_accountings')->insertGetId([
                            'name' => $childName, 'default_code' => $childCode, 'is_active' => 1,
                            'create_by' => $actorId ?? 0,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    } else {
                        $childId = (int) $child->id;
                        if ($child->default_code === null) {
                            DB::table('subhead_accountings')->where('id', $childId)
                                ->update(['default_code' => $childCode]);
                        }
                        if ((int) $child->is_active !== 1) {
                            throw ValidationException::withMessages([
                                'chart' => "Required default Child Account is inactive: {$childName}",
                            ]);
                        }
                    }
                    $stats['children']++;
                    if ($projectId === null) continue;
                    $mapped = DB::table('project_head_subheads')
                        ->where('project_id', $projectId)
                        ->where('head_accounting_id', $headId)
                        ->where('subhead_accounting_id', $childId)
                        ->whereNull('plot_id')->whereNull('customer_id')->first();
                    if (!$mapped) {
                        DB::table('project_head_subheads')->insert([
                            'project_id' => $projectId,
                            'head_accounting_id' => $headId,
                            'subhead_accounting_id' => $childId,
                            'plot_id' => null, 'customer_id' => null,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $stats['mappings']++;
                    } elseif ($mapped->deleted_at !== null) {
                        // Reuse the same ledger identity rather than insert duplicates.
                        DB::table('project_head_subheads')->where('id', $mapped->id)
                            ->update(['deleted_at' => null, 'updated_at' => now()]);
                    }
                }
            }
            // Required legacy head without any child account. Keep existing
            // voucher writer compatibility; do not manufacture a dummy child.
            $this->ensureHeadOnly($projectId, 'Old Project Sale', $actorId);
            return $stats;
        });
    }

    public function installCategories(): array
    {
        if (!Schema::hasColumn('account_types', 'project_id')
            || !Schema::hasTable('project_head_account_types')) {
            throw new \RuntimeException('Run the existing project account type migration first.');
        }
        foreach (['account_types', 'head_accountings', 'subhead_accountings'] as $master) {
            if (!Schema::hasColumn($master, 'default_code')) {
                throw new \RuntimeException('Run the default chart identity migration before installing accounts.');
            }
        }
        $categories = [];
        foreach (config('default_chart_of_accounts.categories', []) as $name) {
            $code = $this->defaultCode('category', $name);
            $existing = DB::table('account_types')->where('default_code', $code)->first()
                ?? DB::table('account_types')->where('name', $name)
                    ->whereNull('project_id')->orderBy('id')->first();
            if (!$existing) {
                $id = DB::table('account_types')->insertGetId([
                    'name' => $name, 'default_code' => $code, 'status' => 1,
                    'project_id' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $id = (int) $existing->id;
                if ($existing->default_code === null) {
                    DB::table('account_types')->where('id', $id)->update(['default_code' => $code]);
                }
                // Default global types are editable: never undo the user's
                // chosen status when installing another project.
            }
            $categories[$name] = (int) $id;
        }
        // Retire obsolete legacy names only when they have no master or
        // project references. Existing historical accounting is untouched.
        foreach (['Assets','Owner','Recovery','Expense','Amanat Payments'] as $legacyName) {
            $old = DB::table('account_types')->whereNull('project_id')
                ->where('name', $legacyName)->first();
            if (!$old || $old->default_code !== null) continue;
            $used = DB::table('head_accountings')->where('acct_type', $old->id)->exists()
                || DB::table('project_head_account_types')
                    ->where('account_type_id', $old->id)->exists();
            if (!$used) {
                DB::table('account_types')->where('id', $old->id)
                    ->update(['status'=>0, 'updated_at'=>now()]);
            }
        }
        return $categories;
    }

    private function definitions(): array
    {
        $definitions = [];
        foreach (config('default_chart_of_accounts.heads', []) as $row) {
            $definitions[] = [
                'head' => $row['name'] ?? '',
                'category' => $row['category'] ?? '',
                'children' => $row['children'] ?? [],
            ];
        }
        foreach (config('default_chart_of_accounts.system_accounts', []) as $row) {
            $definitions[] = [
                'head' => $row['head'],
                'category' => $row['category'],
                'children' => [$row['child']],
            ];
        }
        return $definitions;
    }

    private function ensureHeadOnly(?int $projectId, string $name, ?int $actorId): void
    {
        $code = $this->defaultCode('system-head', $name);
        $head = DB::table('head_accountings')->where('default_code', $code)->first()
            ?? DB::table('head_accountings')->where('name', $name)->whereNull('deleted_at')->first();
        $categoryId = DB::table('account_types')
            ->where('default_code', $this->defaultCode('category', 'SALES & OTHER INCOME'))->value('id');
        if (!$head) {
            $headId = DB::table('head_accountings')->insertGetId([
                'name' => $name, 'default_code' => $code, 'is_active' => 1, 'acct_type' => $categoryId,
                'create_by' => $actorId ?? 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $headId = $head->id;
            if ($head->default_code === null) {
                DB::table('head_accountings')->where('id', $headId)->update(['default_code' => $code]);
            }
        }
        if ($projectId !== null && !DB::table('project_head_account_types')->where('project_id',$projectId)
            ->where('head_accounting_id', $headId)->exists()) {
            DB::table('project_head_account_types')->insert([
                'project_id'=>$projectId,'head_accounting_id'=>$headId,
                'account_type_id'=>$categoryId,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }
    public static function defaultCode(string $kind, string $originalName): string
    {
        // Stable, case-independent, shorter than the indexed varchar(100).
        return 'bm-default-' . $kind . '-' . sha1(mb_strtolower(trim($originalName)));
    }

}
