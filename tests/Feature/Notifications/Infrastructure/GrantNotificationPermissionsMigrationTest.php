<?php

use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * SPEC-019 NOT-R07.1: crear-citaciones and enviar-comunicados granted to base
 * roles in existing institutions, with clean rollback.
 */
test('grants crear-citaciones and enviar-comunicados to existing institutions and rolls back cleanly', function () {
    $institution = tenant(['subdomain' => 'not-perm-mig']);
    RolePermissionSeeder::seedForInstitution($institution);

    $migration = require base_path('database/migrations/2026_11_30_000003_add_notification_permissions_to_existing_institutions.php');

    $migration->down();
    expect(Permission::query()->whereIn('name', ['crear-citaciones', 'enviar-comunicados'])->exists())->toBeFalse();

    $migration->up();

    app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);
    $roles = Role::query()->where('institution_id', $institution->id)->get()->keyBy('name');

    expect($roles['Administrador']->hasPermissionTo('crear-citaciones'))->toBeTrue()
        ->and($roles['Administrador']->hasPermissionTo('enviar-comunicados'))->toBeTrue()
        ->and($roles['Director']->hasPermissionTo('crear-citaciones'))->toBeTrue()
        ->and($roles['Director']->hasPermissionTo('enviar-comunicados'))->toBeTrue()
        ->and($roles['Coordinador']->hasPermissionTo('crear-citaciones'))->toBeTrue()
        ->and($roles['Coordinador']->hasPermissionTo('enviar-comunicados'))->toBeTrue()
        ->and($roles['Docente']->hasPermissionTo('crear-citaciones'))->toBeTrue()
        ->and($roles['Docente']->hasPermissionTo('enviar-comunicados'))->toBeFalse()
        ->and($roles['Representante']->hasPermissionTo('crear-citaciones'))->toBeFalse()
        ->and($roles['Representante']->hasPermissionTo('enviar-comunicados'))->toBeFalse();
});
