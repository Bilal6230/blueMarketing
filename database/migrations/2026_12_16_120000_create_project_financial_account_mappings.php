<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_financial_account_mappings', function(Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('account_key',100);
            $table->unsignedBigInteger('account_mapping_id');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->unique(['project_id','account_key'],'project_financial_role_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('project_financial_account_mappings');
    }
};
