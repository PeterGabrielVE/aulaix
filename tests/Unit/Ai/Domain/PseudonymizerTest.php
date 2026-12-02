<?php

declare(strict_types=1);

use AulaX\Ai\Domain\AiFeature;
use AulaX\Ai\Domain\Pseudonymizer;
use AulaX\Ai\Domain\PseudonymMap;

/**
 * SPEC-021 AIA-R01.1 – R01.4: pure domain pseudonymization of student/guardian
 * identities and free-text PII patterns, with in-memory name restoration only.
 */
test('pseudonymizes known entities and free-text PII patterns and restores only authorized names in memory', function () {
    $map = new PseudonymMap;
    $studentToken = $map->addStudent(
        givenNames: 'María José',
        familyNames: 'Pérez López',
        identification: '11820004321',
        address: 'Av. Bolívar casa 14',
        emergencyPhone: '0414-5551234',
    );
    $guardianToken = $map->addGuardian(
        givenNames: 'Carlos',
        familyNames: 'Pérez',
        document: 'V-15432100',
        phone: '04129998877',
        email: 'carlos.perez@correo.ve',
    );

    $pseudonymizer = new Pseudonymizer;
    $rawPrompt = 'Redactar informe para Maria Jose Perez Lopez (cédula escolar 11820004321). '
        .'Su representante Carlos Pérez (V-15432100, correo carlos.perez@correo.ve, tel 04129998877) '
        .'reportó otro teléfono +58 424-7778899 y correo alterno madre@gmail.com, además de la cédula E-82345678 '
        .'y cédula escolar 11912345678. Vive en Av. Bolívar casa 14.';

    $sealed = $pseudonymizer->seal(
        feature: AiFeature::DescriptiveReport,
        systemInstruction: 'Eres asistente pedagógico.',
        userPrompt: $rawPrompt,
        map: $map,
        maxOutputChars: 2000,
    );

    // Zero real names, IDs, phones, emails or addresses leave the monolith.
    expect($studentToken)->toBe('[ESTUDIANTE_1]')
        ->and($guardianToken)->toBe('[REPRESENTANTE_1]')
        ->and($sealed->userPrompt)
        ->toContain('[ESTUDIANTE_1]')
        ->toContain('[REPRESENTANTE_1]')
        ->toContain(Pseudonymizer::REDACTED)
        ->not->toContain('Maria')
        ->not->toContain('María')
        ->not->toContain('Perez')
        ->not->toContain('Pérez')
        ->not->toContain('Lopez')
        ->not->toContain('López')
        ->not->toContain('Carlos')
        ->not->toContain('11820004321')
        ->not->toContain('15432100')
        ->not->toContain('04129998877')
        ->not->toContain('carlos.perez@correo.ve')
        ->not->toContain('424-7778899')
        ->not->toContain('madre@gmail.com')
        ->not->toContain('82345678')
        ->not->toContain('11912345678')
        ->not->toContain('Bolívar');

    // In-memory restoration brings back ONLY authorized display names, never redacted IDs/contacts.
    $modelReply = '[ESTUDIANTE_1] mostró gran avance con apoyo de [REPRESENTANTE_1] (ref [ID_1], [DATO_PROTEGIDO]).';
    $restored = $pseudonymizer->restore($modelReply, $map);

    expect($restored)->toContain('María José Pérez López')
        ->toContain('Carlos Pérez')
        ->toContain('[ID_1]')
        ->toContain(Pseudonymizer::REDACTED);
});
