<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use Illuminate\Database\Seeder;

class NormativeCatalogsSeeder extends Seeder
{
    public function run(): void
    {
        $diagnoses = [
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'I10X', 'description' => 'Hipertensión esencial (primaria)', 'chapter' => 'Enfermedades del sistema circulatorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'E119', 'description' => 'Diabetes mellitus no insulinodependiente sin mención de complicación', 'chapter' => 'Enfermedades endocrinas, nutricionales y metabólicas'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'J00X', 'description' => 'Rinofaringitis aguda (resfriado común)', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'M545', 'description' => 'Lumbago no especificado', 'chapter' => 'Enfermedades del sistema osteomuscular'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'Z000', 'description' => 'Examen médico general', 'chapter' => 'Factores que influyen en el estado de salud'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'BA00', 'description' => 'Hipertensión esencial', 'chapter' => 'Enfermedades del sistema circulatorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '5A11', 'description' => 'Diabetes mellitus tipo 2', 'chapter' => 'Enfermedades endocrinas'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'CA00', 'description' => 'Nasofaringitis aguda', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'ME84', 'description' => 'Dolor lumbar', 'chapter' => 'Síntomas o signos osteomusculares'],
        ];

        foreach ($diagnoses as $item) {
            DiagnosisCode::query()->updateOrCreate(
                ['system' => $item['system'], 'code' => $item['code']],
                ['description' => $item['description'], 'chapter' => $item['chapter'], 'is_active' => true],
            );
        }

        $procedures = [
            ['code' => '890201', 'description' => 'Consulta de primera vez por medicina general', 'group_code' => '01'],
            ['code' => '890301', 'description' => 'Consulta de control o de seguimiento por medicina general', 'group_code' => '01'],
            ['code' => '890202', 'description' => 'Consulta de primera vez por medicina especializada', 'group_code' => '01'],
            ['code' => '890302', 'description' => 'Consulta de control o de seguimiento por medicina especializada', 'group_code' => '01'],
            ['code' => '890283', 'description' => 'Consulta de primera vez por pediatría', 'group_code' => '01'],
            ['code' => '890250', 'description' => 'Consulta de primera vez por ginecología y obstetricia', 'group_code' => '01'],
            ['code' => '895100', 'description' => 'Electrocardiograma de ritmo o de superficie SOD', 'group_code' => '02'],
            ['code' => '902210', 'description' => 'Hemograma IV (hemoglobina, hematocrito, recuento de eritrocitos, leucocitos y plaquetas)', 'group_code' => '02'],
        ];

        foreach ($procedures as $procedure) {
            CupsProcedure::query()->updateOrCreate(
                ['code' => $procedure['code']],
                ['description' => $procedure['description'], 'group_code' => $procedure['group_code'], 'is_active' => true],
            );
        }
    }
}
