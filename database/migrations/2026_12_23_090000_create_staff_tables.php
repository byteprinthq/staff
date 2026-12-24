<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('color', 20);
            $table->json('rights');
            // Empty lists mean "no limit of this kind". Whether anything is limited at all stands in "only".
            $table->json('limits');
            $table->boolean('keys')->default(false);
            $table->timestamps();
        });
        // One role per person, so that there is never a doubt which rules count.
        Schema::create('staff_members', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->foreignId('role_id')->constrained('staff_roles')->cascadeOnDelete();
            // Seconds since 1970, see Staff\Models\Member.
            foreach (['until', 'told_at', 'created_at', 'updated_at'] as $time) {
                $table->unsignedBigInteger($time)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('staff_roles');
    }
};
