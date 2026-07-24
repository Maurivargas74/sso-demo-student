<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('team_user', function (Blueprint $table) {
            $table->softDeletes();
        });

        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table($tableNames['role_has_permissions'], function (Blueprint $table) {
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table($tableNames['model_has_roles'], function (Blueprint $table) {
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table($tableNames['model_has_permissions'], function (Blueprint $table) {
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('team_user', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table($tableNames['role_has_permissions'], function (Blueprint $table) {
            $table->dropTimestamps();
            $table->dropSoftDeletes();
        });

        Schema::table($tableNames['model_has_roles'], function (Blueprint $table) {
            $table->dropTimestamps();
            $table->dropSoftDeletes();
        });

        Schema::table($tableNames['model_has_permissions'], function (Blueprint $table) {
            $table->dropTimestamps();
            $table->dropSoftDeletes();
        });
    }
};
