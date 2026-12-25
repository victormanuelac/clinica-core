<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use Illuminate\Database\Seeder;

class NormativeCatalogsSeeder extends Seeder
{
    public function run(): void
    {
        $diagnoses = [
            // CIE-10 ambulatorio frecuente (Colombia / SISPRO)
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'I10X', 'description' => 'Hipertensión esencial (primaria)', 'chapter' => 'Enfermedades del sistema circulatorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'E119', 'description' => 'Diabetes mellitus no insulinodependiente sin mención de complicación', 'chapter' => 'Enfermedades endocrinas, nutricionales y metabólicas'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'E785', 'description' => 'Hiperlipidemia no especificada', 'chapter' => 'Enfermedades endocrinas, nutricionales y metabólicas'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'E039', 'description' => 'Hipotiroidismo no especificado', 'chapter' => 'Enfermedades endocrinas, nutricionales y metabólicas'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'J00X', 'description' => 'Rinofaringitis aguda (resfriado común)', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'J029', 'description' => 'Faringitis aguda no especificada', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'J459', 'description' => 'Asma no especificada', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'K219', 'description' => 'Enfermedad del reflujo gastroesofágico sin esofagitis', 'chapter' => 'Enfermedades del sistema digestivo'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'K297', 'description' => 'Gastritis no especificada', 'chapter' => 'Enfermedades del sistema digestivo'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'M545', 'description' => 'Lumbago no especificado', 'chapter' => 'Enfermedades del sistema osteomuscular'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'M179', 'description' => 'Gonartrosis no especificada', 'chapter' => 'Enfermedades del sistema osteomuscular'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'G439', 'description' => 'Migraña no especificada', 'chapter' => 'Enfermedades del sistema nervioso'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'N390', 'description' => 'Infección de vías urinarias, sitio no especificado', 'chapter' => 'Enfermedades del sistema genitourinario'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'F419', 'description' => 'Trastorno de ansiedad no especificado', 'chapter' => 'Trastornos mentales y del comportamiento'],
            ['system' => DiagnosisSystem::Cie10->value, 'code' => 'Z000', 'description' => 'Examen médico general', 'chapter' => 'Factores que influyen en el estado de salud'],

            // Equivalencias CIE-11 (OMS / Res. 948 de 2026)
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'BA00', 'description' => 'Hipertensión esencial', 'chapter' => 'Enfermedades del sistema circulatorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '5A11', 'description' => 'Diabetes mellitus tipo 2', 'chapter' => 'Enfermedades endocrinas'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '5C80', 'description' => 'Hiperlipoproteinemia', 'chapter' => 'Enfermedades endocrinas'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '5A00', 'description' => 'Hipotiroidismo', 'chapter' => 'Enfermedades endocrinas'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'CA00', 'description' => 'Nasofaringitis aguda', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'CA02', 'description' => 'Faringitis aguda', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'CA23', 'description' => 'Asma', 'chapter' => 'Enfermedades del sistema respiratorio'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'DA22', 'description' => 'Enfermedad por reflujo gastroesofágico', 'chapter' => 'Enfermedades del sistema digestivo'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'DA42', 'description' => 'Gastritis', 'chapter' => 'Enfermedades del sistema digestivo'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'ME84', 'description' => 'Dolor lumbar', 'chapter' => 'Síntomas o signos osteomusculares'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'FA01', 'description' => 'Osteoartritis de la rodilla', 'chapter' => 'Enfermedades del sistema osteomuscular'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '8A80', 'description' => 'Migraña', 'chapter' => 'Enfermedades del sistema nervioso'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'GC08', 'description' => 'Infección de vías urinarias', 'chapter' => 'Enfermedades del sistema genitourinario'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => '6B00', 'description' => 'Trastorno de ansiedad generalizada', 'chapter' => 'Trastornos mentales'],
            ['system' => DiagnosisSystem::Cie11->value, 'code' => 'QA00', 'description' => 'Contacto con los servicios de salud para examen general', 'chapter' => 'Factores que influyen en el estado de salud'],
        ];

        foreach ($diagnoses as $item) {
            DiagnosisCode::query()->updateOrCreate(
                ['system' => $item['system'], 'code' => $item['code']],
                ['description' => $item['description'], 'chapter' => $item['chapter'], 'is_active' => true],
            );
        }

        $procedures = [
            ['code' => '890201', 'description' => 'Consulta de primera vez por medicina general', 'group_code' => '01', 'service_code' => '328'],
            ['code' => '890301', 'description' => 'Consulta de control o de seguimiento por medicina general', 'group_code' => '01', 'service_code' => '328'],
            ['code' => '890202', 'description' => 'Consulta de primera vez por medicina especializada', 'group_code' => '01'],
            ['code' => '890302', 'description' => 'Consulta de control o de seguimiento por medicina especializada', 'group_code' => '01'],
            ['code' => '890283', 'description' => 'Consulta de primera vez por pediatría', 'group_code' => '01', 'service_code' => '342'],
            ['code' => '890383', 'description' => 'Consulta de control o de seguimiento por pediatría', 'group_code' => '01', 'service_code' => '342'],
            ['code' => '890250', 'description' => 'Consulta de primera vez por ginecología y obstetricia', 'group_code' => '01', 'service_code' => '320'],
            ['code' => '890350', 'description' => 'Consulta de control o de seguimiento por ginecología y obstetricia', 'group_code' => '01', 'service_code' => '320'],
            ['code' => '890228', 'description' => 'Consulta de primera vez por cardiología', 'group_code' => '01', 'service_code' => '302'],
            ['code' => '890278', 'description' => 'Consulta de primera vez por ortopedia y traumatología', 'group_code' => '01', 'service_code' => '339'],
            ['code' => '890238', 'description' => 'Consulta de primera vez por dermatología', 'group_code' => '01', 'service_code' => '308'],
            ['code' => '890274', 'description' => 'Consulta de primera vez por neurología', 'group_code' => '01', 'service_code' => '332'],
            ['code' => '890208', 'description' => 'Consulta de primera vez por psicología', 'group_code' => '01', 'service_code' => '344'],
            ['code' => '895100', 'description' => 'Electrocardiograma de ritmo o de superficie SOD', 'group_code' => '02'],
            ['code' => '902210', 'description' => 'Hemograma IV (hemoglobina, hematocrito, recuento de eritrocitos, leucocitos y plaquetas)', 'group_code' => '02', 'service_code' => '706'],
            ['code' => '903841', 'description' => 'Glucosa en suero u otro fluido diferente a orina', 'group_code' => '02', 'service_code' => '706'],
            ['code' => '903818', 'description' => 'Colesterol total y perfil lipídico', 'group_code' => '02', 'service_code' => '706'],
            ['code' => '903895', 'description' => 'Creatinina en suero u otros fluidos', 'group_code' => '02', 'service_code' => '706'],
        ];

        foreach ($procedures as $procedure) {
            CupsProcedure::query()->updateOrCreate(
                ['code' => $procedure['code']],
                ['description' => $procedure['description'], 'group_code' => $procedure['group_code'], 'service_code' => $procedure['service_code'] ?? null, 'is_active' => true],
            );
        }

        $medications = [
            ['cum_code' => '19934561-01', 'ium_code' => '1C10000101', 'dci_name' => 'Losartán potásico', 'concentration' => '50 mg', 'pharmaceutical_form' => 'Tableta recubierta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19912345-01', 'ium_code' => '1A10000201', 'dci_name' => 'Metformina clorhidrato', 'concentration' => '850 mg', 'pharmaceutical_form' => 'Tableta recubierta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19945678-01', 'ium_code' => '1C10000301', 'dci_name' => 'Atorvastatina cálcica', 'concentration' => '20 mg', 'pharmaceutical_form' => 'Tableta recubierta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19923456-01', 'ium_code' => '1A02000401', 'dci_name' => 'Omeprazol', 'concentration' => '20 mg', 'pharmaceutical_form' => 'Cápsula con gránulos gastrorresistentes', 'unit_measure' => 'CAP'],
            ['cum_code' => '19900112-01', 'ium_code' => '1N02000501', 'dci_name' => 'Acetaminofén (Paracetamol)', 'concentration' => '500 mg', 'pharmaceutical_form' => 'Tableta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19956789-01', 'ium_code' => '1H03000601', 'dci_name' => 'Levotiroxina sódica', 'concentration' => '50 mcg', 'pharmaceutical_form' => 'Tableta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19967890-01', 'ium_code' => '1J01000701', 'dci_name' => 'Amoxicilina', 'concentration' => '500 mg', 'pharmaceutical_form' => 'Cápsula dura', 'unit_measure' => 'CAP'],
            ['cum_code' => '19978901-01', 'ium_code' => '1C09000801', 'dci_name' => 'Enalapril maleato', 'concentration' => '20 mg', 'pharmaceutical_form' => 'Tableta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19989012-01', 'ium_code' => '1C03000901', 'dci_name' => 'Hidroclorotiazida', 'concentration' => '25 mg', 'pharmaceutical_form' => 'Tableta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19990123-01', 'ium_code' => '1R03001001', 'dci_name' => 'Salbutamol sulfato', 'concentration' => '100 mcg/dosis', 'pharmaceutical_form' => 'Suspensión para inhalación', 'unit_measure' => 'INH'],
            ['cum_code' => '19911223-01', 'ium_code' => '1M01001101', 'dci_name' => 'Ibuprofeno', 'concentration' => '400 mg', 'pharmaceutical_form' => 'Tableta recubierta', 'unit_measure' => 'TAB'],
            ['cum_code' => '19922334-01', 'ium_code' => '1B01001201', 'dci_name' => 'Ácido acetilsalicílico', 'concentration' => '100 mg', 'pharmaceutical_form' => 'Tableta recubierta entérica', 'unit_measure' => 'TAB'],
        ];

        foreach ($medications as $medication) {
            MedicationCode::query()->updateOrCreate(
                ['cum_code' => $medication['cum_code']],
                [
                    'ium_code' => $medication['ium_code'],
                    'dci_name' => $medication['dci_name'],
                    'concentration' => $medication['concentration'],
                    'pharmaceutical_form' => $medication['pharmaceutical_form'],
                    'unit_measure' => $medication['unit_measure'],
                    'is_active' => true,
                ],
            );
        }
    }
}
