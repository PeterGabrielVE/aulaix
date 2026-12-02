<?php

use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * SPEC-021 AIA-R07.1: migration grants usar-asistente-ia to Administrador,
 * Director, Coordinador and Docente (never Representante nor Estudiante) in
 * existing institutions and rolls back cleanly.
 */
test('grants usar-asistente-ia to staff roles in existing institutions and rolls back cleanly', function () {
    $institution = tenant(['subdomain' => 'ai-perm-mig']);
    RolePermissionSeeder::seedForInstitution($institution);

    $migration = require database_path('migrations/2026_12_02_000001_add_ai_permission_to_existing_institutions.php');

    // Roll back first to simulate a pre-SPEC-021 database, then run up().
    $migration->down();
    expect(Permission::query()->where('name', 'usar-asistente-ia')->exists())->toBeFalse();

    $migration->up();

    app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (['Administrador', 'Director', 'Coordinador', 'Docente'] as $roleName) {
        $role = Role::query()->where('institution_id', $institution->id)->where('name', $roleName)->firstOrFail();
        expect($role->hasPermissionTo('usar-asistente-ia'))->toBeTrue("{$roleName} should have usar-asistente-ia");
    }

    foreach (['Representante', 'Estudiante'] as $roleName) {
        $role = Role::query()->where('institution_id', $institution->id)->where('name', $roleName)->firstOrFail();
        expect($role->hasPermissionTo('usar-asistente-ia'))->toBeFalse("{$roleName} must NOT have usar-asistente-ia");
    }

    // Re-running down() removes the permission cleanly, then up() leaves state clean for subsequent assertions.
    $migration->down();
    expect(Permission::query()->where('name', 'usar-asistente-ia')->exists())->toBeFalse();
    $migration->up();
    expect(Permission::query()->where('name', 'usar-asistente-ia')->exists())->toBeTrue();
});
