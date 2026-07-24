<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rbac_changes', function (Blueprint $table) {
            $table->id();
            $table->string('change_scope'); // role, permission, role_permission, user_role, user_permission, team_user
            $table->string('operation'); // create, update, delete, attach, detach, sync
            $table->string('entity_type')->nullable(); // model class for polymorphic reference
            $table->string('entity_id')->nullable(); // supports UUID and integer primary keys
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable(); // extra context (role name, user id, etc.)
            $table->timestamp('changed_at');
            $table->timestamps();
            $table->softDeletes();

            $table->index('change_scope');
            $table->index('changed_at');
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbac_changes');
    }
};
