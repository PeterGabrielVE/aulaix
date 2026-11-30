<?php

use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * SPEC-018 ASI-R08.1: registrar-asistencia and gestionar-asistencia granted to
 * base roles in existing institutions, with clean rollback.
 */
test('grants registrar-asistencia and gestionar-asistencia to existing institutions and rolls back cleanly', function () {
    $institution = tenant(['subdomain' => 'asi-perm-mig']);
    RolePermissionSeeder::seedForInstitution($institution);

    $migration = require base_path('database/migrations/2026_11_30_000001_add_attendance_permissions_to_existing_institutions.php');

    $migration->down();
    expect(Permission::query()->whereIn('name', ['registrar-asistencia', 'gestionar-asistencia'])->exists())->toBeFalse();

    $migration->up();

    app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);
    $roles = Role::query()->where('institution_id', $institution->id)->get()->keyBy('name');

    expect($roles['Administrador']->hasPermissionTo('registrar-asistencia'))->toBeTrue()
        ->and($roles['Administrador']->hasPermissionTo('gestionar-asistencia'))->toBeTrue()
        ->and($roles['Director']->hasPermissionTo('registrar-asistencia'))->toBeTrue()
        ->and($roles['Director']->hasPermissionTo('gestionar-asistencia'))->toBeTrue()
        ->and($roles['Coordinador']->hasPermissionTo('registrar-asistencia'))->toBeTrue()
        ->and($roles['Coordinador']->hasPermissionTo('gestionar-asistencia'))->toBeTrue()
        ->and($roles['Docente']->hasPermissionTo('registrar-asistencia'))->toBeTrue()
        ->and($roles['Docente']->hasPermissionTo('gestionar-asistencia'))->toBeFalse()
        ->and($roles['Representante']->hasPermissionTo('registrar-asistencia'))->toBeFalse()
        ->and($roles['Representante']->hasPermissionTo('gestionar-asistencia'))->toBeFalse()
        ->and($roles['Estudiante']->hasPermissionTo('registrar-asistencia'))->toBeFalse();
});
