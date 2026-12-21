<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class AppHelperProductionDependencyTest extends TestCase {
 public function test_app_helper_does_not_depend_on_phpunit(): void {
 $source=file_get_contents(__DIR__.'/../../app/Helpers/AppHelper.php');
 $this->assertStringNotContainsString('PHPUnit\\Framework',$source);
 $this->assertStringContainsString('is_null($id)',$source);
 }
}
