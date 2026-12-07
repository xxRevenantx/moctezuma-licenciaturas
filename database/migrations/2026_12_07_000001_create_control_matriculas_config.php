<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('control_matriculas_config',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->string('modo',20);$t->unsignedSmallInteger('plazo');$t->unsignedSmallInteger('proximos');$t->timestamps();}); }
    public function down(): void { Schema::dropIfExists('control_matriculas_config'); }
};
