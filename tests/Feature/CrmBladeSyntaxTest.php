<?php

namespace Tests\Feature;

use Illuminate\View\Compilers\BladeCompiler;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class CrmBladeSyntaxTest extends TestCase
{
    public function test_crm_dashboard_and_management_templates_compile_to_valid_php(): void
    {
        $compiler = app(BladeCompiler::class);
        foreach ([
            'admin.crm.dashboard',
            'admin.crm.role_dashboard',
            'admin.crm.management',
            'admin.crm.management_scope',
            'admin.crm.ai_monitoring',
            'admin.crm.kpi_reports',
        ] as $view) {
            $path = app('view')->getFinder()->find($view);
            $compiled = $compiler->compileString(file_get_contents($path));
            $file = tempnam(sys_get_temp_dir(), 'crm-blade-');
            self::assertNotFalse($file);
            try {
                file_put_contents($file, $compiled);
                $process = new Process([PHP_BINARY, '-l', $file]);
                $process->run();
                self::assertTrue($process->isSuccessful(), $view.': '.$process->getOutput().$process->getErrorOutput());
            } finally {
                unlink($file);
            }
        }
    }
}
