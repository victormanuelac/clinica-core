<?php

declare(strict_types=1);

use App\Enums\BiologicalSex;
use App\Enums\ColombianDocumentType;
use App\Support\ColombianId\ColombianIdParser;

test('parses pipe-delimited Colombian ID payload', function (): void {
    $parser = new ColombianIdParser;

    $result = $parser->parse('CC|1098765432|GOMEZ|LOPEZ|MARIA|FERNANDA|1990-05-14|F');

    expect($result)->not->toBeNull()
        ->and($result->documentType)->toBe(ColombianDocumentType::Cc)
        ->and($result->documentNumber)->toBe('1098765432')
        ->and($result->lastName)->toBe('Gomez Lopez')
        ->and($result->firstName)->toBe('Maria Fernanda')
        ->and($result->birthDate)->toBe('1990-05-14')
        ->and($result->biologicalSex)->toBe(BiologicalSex::Female);
});

test('parses JSON digital ID QR payload', function (): void {
    $parser = new ColombianIdParser;

    $result = $parser->parse(json_encode([
        'document_type' => 'CC',
        'document_number' => '001022334455',
        'first_name' => 'JUAN CARLOS',
        'last_name' => 'PEREZ DIAZ',
        'birth_date' => '19851120',
        'sex' => 'M',
    ], JSON_THROW_ON_ERROR));

    expect($result)->not->toBeNull()
        ->and($result->documentNumber)->toBe('1022334455')
        ->and($result->firstName)->toBe('Juan Carlos')
        ->and($result->lastName)->toBe('Perez Diaz')
        ->and($result->birthDate)->toBe('1985-11-20')
        ->and($result->biologicalSex)->toBe(BiologicalSex::Male);
});

test('parses key-value scanner payload', function (): void {
    $parser = new ColombianIdParser;

    $result = $parser->parse('TIPO=CE;DOC=998877;APE=MARTINEZ;NOM=LAURA;FN=04/02/1992;SEXO=F');

    expect($result)->not->toBeNull()
        ->and($result->documentType)->toBe(ColombianDocumentType::Ce)
        ->and($result->documentNumber)->toBe('998877')
        ->and($result->birthDate)->toBe('1992-02-04');
});

test('parses compact PDF417 payload', function (): void {
    $parser = new ColombianIdParser;

    $result = $parser->parse("PubDSK_1\00001098765432 ROJAS TORRES ANDRES FELIPE M 19880719");

    expect($result)->not->toBeNull()
        ->and($result->documentNumber)->toBe('1098765432')
        ->and($result->lastName)->toBe('Rojas Torres')
        ->and($result->firstName)->toBe('Andres Felipe')
        ->and($result->birthDate)->toBe('1988-07-19')
        ->and($result->biologicalSex)->toBe(BiologicalSex::Male);
});

test('returns null on empty or invalid payload', function (string $payload): void {
    $parser = new ColombianIdParser;

    expect($parser->parse($payload))->toBeNull();
})->with([
    'empty' => ['   '],
    'garbage' => ['not-a-valid-colombian-id'],
    'invalid json' => ['{broken'],
]);
