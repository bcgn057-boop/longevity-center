<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\AssessmentKind;
use App\Enums\IntakeStatus;
use App\Enums\ProtocolFrequency;
use App\Enums\ProtocolItemType;
use App\Enums\Sex;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Biomarker;
use App\Models\FunctionalAssessment;
use App\Models\LabPartner;
use App\Models\LabReport;
use App\Models\LabRequisition;
use App\Models\LabResult;
use App\Models\Patient;
use App\Models\PatientGoal;
use App\Models\PatientGoalCheckin;
use App\Models\PatientIntakeForm;
use App\Models\Prescription;
use App\Models\ProtocolItem;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A fully populated demo patient for India: an Indian doctor and patient with
 * a login, an intake form, goals, functional assessments, lab orders and
 * released reports. Every report comes from one of the four lab partners.
 * Safe to re-run: does nothing if the demo account already exists.
 */
class DemoPatientSeeder extends Seeder
{
    public const EMAIL = 'arjun.mehta@longevity.test';

    public const PASSWORD = 'password';

    public const DOCTOR_EMAIL = 'priya.nair@longevity.test';

    /**
     * Results by lab partner and test. Each marker is
     * code => [unit, ref low, ref high, [baseline, 4 months, latest]].
     * A null in the list means the marker was not part of that visit.
     */
    private const TATA_BLOOD_PANEL = [
        'apob' => ['mg/dL', 40, 90, [118, 104, 92]],
        'ldl_c' => ['mg/dL', 0, 100, [138, 124, 108]],
        'hdl_c' => ['mg/dL', 40, 100, [36, 41, 46]],
        'total_cholesterol' => ['mg/dL', 0, 200, [218, 198, 176]],
        'triglycerides' => ['mg/dL', 0, 150, [214, 172, 138]],
        'glucose_fasting' => ['mg/dL', 70, 99, [112, 102, 94]],
        'hba1c' => ['%', 4.0, 5.6, [6.1, 5.8, 5.5]],
        'insulin_fasting' => ['µIU/mL', 2, 8, [16.4, 11.8, 8.2]],
        'uric_acid' => ['mg/dL', 3.5, 7.0, [7.4, 6.8, 6.1]],
        'tsh' => ['mIU/L', 0.4, 4.0, [3.1, 2.8, 2.6]],
        'vitamin_d_25oh' => ['ng/mL', 30, 100, [14, 29, 46]],
        'vitamin_b12' => ['pg/mL', 211, 911, [182, 340, 520]],
        'ferritin' => ['ng/mL', 30, 400, [168, 142, 118]],
        'creatinine' => ['mg/dL', 0.7, 1.3, [0.96, 0.94, 0.92]],
        'egfr' => ['mL/min/1.73m²', 90, 120, [98, 100, 102]],
        'alt' => ['U/L', 7, 40, [52, 38, 29]],
        'ast' => ['U/L', 10, 40, [38, 31, 26]],
        'ggt' => ['U/L', 8, 61, [58, 44, 33]],
        'hemoglobin' => ['g/dL', 13, 17, [14.2, 14.6, 14.9]],
        'testosterone_total' => ['ng/dL', 300, 1000, [380, 450, 520]],
        'shbg' => ['nmol/L', 10, 57, [24, 28, 32]],
        'dhea_s' => ['µg/dL', 80, 560, [180, 205, 230]],
        'cortisol_am' => ['µg/dL', 6, 18, [18.8, 15.9, 13.2]],
    ];

    private const AMMO_INFLAMMATORY = [
        'hs_crp' => ['mg/L', 0, 1.0, [3.1, 1.2]],
        'il_6' => ['pg/mL', 0, 7, [8.4, 4.1]],
        'tnf_alpha' => ['pg/mL', 0, 8.1, [10.4, 7.4]],
        'homocysteine' => ['µmol/L', 5, 15, [15.8, 10.9]],
    ];

    public function run(): void
    {
        if (User::where('email', self::EMAIL)->exists()) {
            return;
        }

        $this->call([BiomarkerSeeder::class, LabPartnerSeeder::class]);

        $doctor = User::where('email', self::DOCTOR_EMAIL)->first()
            ?? User::factory()->withRole(UserRole::Doctor)->create([
                'name' => 'Dr. Priya Nair',
                'email' => self::DOCTOR_EMAIL,
                'password' => self::PASSWORD,
            ]);

        $user = User::factory()->withRole(UserRole::Patient)->create([
            'name' => 'Arjun Mehta',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $patient = $this->patient($user, $doctor);
        $this->intake($patient, $doctor);
        $this->assessments($patient, $doctor);
        $this->labs($patient, $doctor);
        $this->goals($patient, $doctor);
        $this->protocol($patient, $doctor);
        $this->appointments($patient, $doctor);
    }

    private function patient(User $user, User $doctor): Patient
    {
        $patient = new Patient([
            'first_name' => 'Arjun',
            'last_name' => 'Mehta',
            'sex' => Sex::Male,
            'date_of_birth' => '1979-08-23',
            'email' => self::EMAIL,
            'phone' => '+919820012345',
            'address' => 'Flat 402, Sai Heights, Baner Road, Pune, Maharashtra 411045',
            'medical_history' => 'Pre-diabetes since 2022, raised triglycerides, fatty liver (grade 1) on ultrasound. Vegetarian. Father had a heart attack at 54.',
            'allergies' => 'Sulfa drugs',
        ]);
        $patient->user_id = $user->id;
        $patient->created_by = $doctor->id;
        $patient->goals = 'Reverse pre-diabetes, bring triglycerides and liver enzymes to normal, lose 8 kg and build energy and stamina.';
        $patient->save();

        $patient->emergencyContacts()->create([
            'name' => 'Neha Mehta',
            'relationship' => 'spouse',
            'phone' => '+919820054321',
        ]);

        return $patient;
    }

    private function intake(Patient $patient, User $doctor): void
    {
        $form = new PatientIntakeForm;
        $form->patient_id = $patient->id;
        $form->doctor_id = $doctor->id;
        $form->status = IntakeStatus::Completed;
        $form->sent_at = now()->subDays(250);
        $form->submitted_at = now()->subDays(248);
        $form->submitted_by = $patient->user_id;

        $form->demographics = [
            'occupation' => 'Software engineering manager',
            'ethnicity' => 'Indian (Gujarati)',
            'phone' => '+919820012345',
            'address' => 'Flat 402, Sai Heights, Baner Road, Pune, Maharashtra 411045',
            'primary_physician' => 'Dr. Suresh Kulkarni, Baner',
            'emergency_name' => 'Neha Mehta',
            'emergency_relationship' => 'spouse',
            'emergency_phone' => '+919820054321',
        ];
        $form->conditions = [
            'diabetes' => ['present' => true, 'age_at_diagnosis' => 43, 'years' => 3, 'medications' => 'Metformin 500 mg'],
            'high_cholesterol' => ['present' => true, 'age_at_diagnosis' => 42, 'years' => 4],
            'liver_disease' => ['present' => true, 'age_at_diagnosis' => 44, 'years' => 2, 'medications' => 'Lifestyle management'],
            'other' => 'Vitamin D and B12 deficiency, diagnosed 2023.',
        ];
        $form->surgeries = [
            'tonsillectomy' => ['present' => true, 'age' => 9],
        ];
        $form->medications = [
            ['category' => 'medication', 'name' => 'Metformin', 'dose' => '500 mg', 'frequency' => 'Once daily after dinner', 'duration' => '2 years'],
            ['category' => 'supplement', 'name' => 'Vitamin D3', 'dose' => '60,000 IU', 'frequency' => 'Once a week', 'duration' => '8 months'],
            ['category' => 'supplement', 'name' => 'Methylcobalamin (B12)', 'dose' => '1500 mcg', 'frequency' => 'Once daily', 'duration' => '8 months'],
        ];
        $form->substances = [
            'alcohol' => ['present' => true, 'frequency' => 'Socially, 2 to 3 drinks a month'],
        ];
        $form->lifestyle = [
            'activity_level' => 'under_60',
            'activity_type' => 'Evening walks, occasional badminton',
            'sleep_duration' => '6_7',
            'stress' => 'high',
            'diet_pattern' => 'plant',
            'diet_carbs' => 'high',
            'diet_protein' => 'low',
            'diet_fibre' => 'moderate',
        ];
        $form->family_history = [
            'diabetes' => ['present' => true, 'relatives' => 'Father, paternal uncle'],
            'high_blood_pressure' => ['present' => true, 'relatives' => 'Father, mother'],
            'high_cholesterol' => ['present' => true, 'relatives' => 'Father'],
            'premature_heart_attack' => ['present' => true, 'relatives' => 'Father (age 54)'],
        ];
        $form->vaccinations = [
            'covid' => 'yes',
            'covid_doses' => 3,
            'covid_last_dose' => 'February 2022',
            'others' => 'Hepatitis B, typhoid, influenza (2025)',
        ];
        $form->functional = [
            'height_cm' => 172, 'weight_kg' => 84.5, 'waist_cm' => 98,
            'systolic_bp' => 134, 'diastolic_bp' => 86,
            'chair_stand_reps' => 14, 'walk_6min_m' => 460,
        ];
        $form->clinical = [
            'hba1c' => 6.1, 'fasting_insulin' => 16.4, 'fasting_glucose' => 112,
            'metabolic_score' => 48, 'brain_fog' => 'moderate',
            'hscrp' => 3.1, 'homocysteine' => 15.8, 'uric_acid' => 7.4,
            'inflammatory_score' => 52, 'tiredness' => 'moderate',
            'recovery_score' => 44, 'constipation' => 'mild', 'ggt' => 58,
            'liver_gut_score' => 50, 'lp_a_apob' => 'Lp(a) 38 nmol/L / ApoB 118 mg/dL',
            'risk_score' => 61,
            'score_notes' => 'Metabolic syndrome features with high cardiometabolic risk. Strong family history.',
        ];
        $form->save();
    }

    private function assessments(Patient $patient, User $doctor): void
    {
        $visits = [
            [250, ['height_cm' => 172, 'weight_kg' => 84.5, 'waist_cm' => 98, 'systolic_bp' => 134, 'diastolic_bp' => 86, 'grip_left_kg' => 33.0, 'grip_right_kg' => 36.5, 'chair_stand_reps' => 14, 'walk_6min_m' => 460, 'metabolic_score' => 48, 'inflammatory_score' => 52, 'recovery_score' => 44, 'liver_gut_score' => 50, 'risk_score' => 61]],
            [120, ['height_cm' => 172, 'weight_kg' => 80.2, 'waist_cm' => 93, 'systolic_bp' => 128, 'diastolic_bp' => 82, 'grip_left_kg' => 35.0, 'grip_right_kg' => 38.0, 'chair_stand_reps' => 17, 'walk_6min_m' => 510, 'metabolic_score' => 64, 'inflammatory_score' => 66, 'recovery_score' => 60, 'liver_gut_score' => 63, 'risk_score' => 46]],
            [12, ['height_cm' => 172, 'weight_kg' => 76.8, 'waist_cm' => 88, 'systolic_bp' => 122, 'diastolic_bp' => 78, 'grip_left_kg' => 37.0, 'grip_right_kg' => 40.0, 'chair_stand_reps' => 21, 'walk_6min_m' => 560, 'metabolic_score' => 78, 'inflammatory_score' => 80, 'recovery_score' => 74, 'liver_gut_score' => 76, 'risk_score' => 31]],
        ];

        foreach ($visits as [$daysAgo, $measurements]) {
            $this->assessment($patient, $doctor, AssessmentKind::Functional, $daysAgo, $measurements, FunctionalAssessment::VIA_CLINIC);
        }

        $this->assessment($patient, $doctor, AssessmentKind::AtHome, 5, [
            'height_cm' => 172, 'weight_kg' => 76.2, 'waist_cm' => 87.5, 'systolic_bp' => 120, 'diastolic_bp' => 77,
        ], FunctionalAssessment::VIA_PORTAL, $patient->user);

        $this->assessment($patient, $doctor, AssessmentKind::AtCenter, 12, [
            'grip_left_kg' => 37.0, 'grip_right_kg' => 40.0, 'chair_stand_reps' => 21, 'walk_6min_m' => 560,
        ], FunctionalAssessment::VIA_CLINIC);
    }

    private function assessment(Patient $patient, User $by, AssessmentKind $kind, int $daysAgo, array $measurements, string $via, ?User $recorder = null): void
    {
        $assessment = new FunctionalAssessment([
            'kind' => $kind,
            'measured_on' => now()->subDays($daysAgo)->toDateString(),
            'measurements' => $measurements,
            'notes' => $via === FunctionalAssessment::VIA_PORTAL ? 'Measured at home.' : null,
        ]);
        $assessment->patient_id = $patient->id;
        $assessment->recorded_by = ($recorder ?? $by)->id;
        $assessment->recorded_via = $via;
        $assessment->save();
    }

    private function labs(Patient $patient, User $doctor): void
    {
        $partners = LabPartner::whereIn('code', ['tata_1mg', 'ammogenomics', 'strand', 'biocogniz'])->get()->keyBy('code');
        $biomarkers = Biomarker::all()->keyBy('code');

        // TATA 1MG blood panels: baseline, 4 months, latest.
        foreach ([[240, 0], [120, 1], [14, 2]] as [$daysAgo, $i]) {
            $order = $this->requisition($patient, $doctor, $partners['tata_1mg'], ['blood_tests'], $daysAgo + 3, 'Fasting 10 to 12 hours. Morning draw.');
            $values = array_map(fn ($m) => [$m[0], $m[1], $m[2], $m[3][$i]], self::TATA_BLOOD_PANEL);
            $this->report($patient, $doctor, $partners['tata_1mg'], $order, $daysAgo, $values, $biomarkers, true);
        }

        // Ammogenomics inflammatory markers: 4 months and latest.
        foreach ([[118, 0], [12, 1]] as [$daysAgo, $i]) {
            $order = $this->requisition($patient, $doctor, $partners['ammogenomics'], ['inflammatory_markers'], $daysAgo + 3);
            $values = array_map(fn ($m) => [$m[0], $m[1], $m[2], $m[3][$i]], self::AMMO_INFLAMMATORY);
            $this->report($patient, $doctor, $partners['ammogenomics'], $order, $daysAgo, $values, $biomarkers, true);
        }

        // Ammogenomics mitochondrial assay.
        $order = $this->requisition($patient, $doctor, $partners['ammogenomics'], ['mitochondrial_assay'], 15);
        $this->report($patient, $doctor, $partners['ammogenomics'], $order, 12, [
            'mtdna_copy_number' => ['copies/cell', 150, 400, 284],
        ], $biomarkers, true);

        // Strand: circulating tumour cells, reported but still waiting for the doctor's review.
        $order = $this->requisition($patient, $doctor, $partners['strand'], ['circulating_tumour_cells'], 9);
        $this->report($patient, $doctor, $partners['strand'], $order, 4, [
            'ctc_count' => ['cells/7.5 mL', 0, 1, 0],
        ], $biomarkers, false);

        // Orders still waiting for results.
        $this->requisition($patient, $doctor, $partners['biocogniz'], ['nutrigenomics'], 3, 'Saliva kit sent to the patient\'s address in Pune.');
        $this->requisition($patient, $doctor, $partners['ammogenomics'], ['rna_profiling'], 2);
    }

    private function requisition(Patient $patient, User $doctor, LabPartner $partner, array $tests, int $daysAgo, ?string $instructions = null): LabRequisition
    {
        $order = new LabRequisition(['tests' => $tests, 'instructions' => $instructions]);
        $order->patient_id = $patient->id;
        $order->lab_partner_id = $partner->id;
        $order->ordered_by = $doctor->id;
        $order->save();
        $order->forceFill(['created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $order;
    }

    private function report(Patient $patient, User $doctor, LabPartner $partner, LabRequisition $order, int $daysAgo, array $values, $biomarkers, bool $release): void
    {
        $report = new LabReport([
            'collected_at' => now()->subDays($daysAgo)->setTime(7, 30),
            'lab_name' => $partner->name,
            'notes' => 'Sample collected at home by the lab phlebotomist.',
        ]);
        $report->patient_id = $patient->id;
        $report->lab_partner_id = $partner->id;
        $report->lab_requisition_id = $order->id;
        $report->entered_by = $doctor->id;
        $report->save();

        foreach ($values as $code => [$unit, $low, $high, $value]) {
            $result = new LabResult([
                'biomarker_id' => $biomarkers[$code]->id,
                'value' => (string) $value,
                'unit' => $unit,
                'reference_low' => $low,
                'reference_high' => $high,
            ]);
            $result->lab_report_id = $report->id;
            $result->entered_by = $doctor->id;
            $result->save();
        }

        $order->markReported();

        if ($release) {
            $report->release($doctor);
        }
    }

    private function goals(Patient $patient, User $doctor): void
    {
        $goals = [
            ['Reverse pre-diabetes', 'Bring HbA1c below 5.7% and fasting insulin under 8 µIU/mL.', 250, 60, 85, 'active', [[40, 'HbA1c down to 5.8%.'], [70, 'Fasting glucose in the normal range.'], [85, 'HbA1c 5.5%, insulin 8.2.']]],
            ['Lose 8 kg and trim waist', 'Target weight 76 kg, waist under 90 cm.', 250, -5, 100, 'achieved', [[50, 'Down 4.3 kg.'], [100, 'Reached 76.8 kg and waist 88 cm.']]],
            ['Normalise liver enzymes', 'ALT and GGT in the normal range; fatty liver improving.', 250, 90, 80, 'active', [[45, 'ALT 38.'], [80, 'ALT 29, GGT 33.']]],
            ['Walk 8,000 steps daily', 'Build a daily walking habit, including a 20-minute walk after dinner.', 120, 60, 55, 'active', [[30, 'Averaging 5,500 steps.'], [55, 'Averaging 7,000 steps.']]],
        ];

        foreach ($goals as [$title, $notes, $startedAgo, $targetIn, $progress, $status, $checkins]) {
            $goal = new PatientGoal([
                'title' => $title,
                'notes' => $notes,
                'started_on' => now()->subDays($startedAgo)->toDateString(),
                'target_date' => now()->addDays($targetIn)->toDateString(),
                'created_by' => $doctor->id,
            ]);
            $goal->patient_id = $patient->id;
            $goal->save();

            foreach ($checkins as $n => [$value, $note]) {
                $checkin = new PatientGoalCheckin(['progress' => $value, 'note' => $note, 'created_by' => $doctor->id]);
                $checkin->patient_goal_id = $goal->id;
                $checkin->save();
                $checkin->forceFill(['created_at' => now()->subDays(max(1, $startedAgo - 40 * ($n + 1)))])->saveQuietly();
            }

            $goal->forceFill(['progress' => $progress, 'status' => $status])->saveQuietly();
            if ($status === 'achieved') {
                $goal->forceFill(['achieved_on' => now()->subDays(12)->toDateString()])->saveQuietly();
            }
        }
    }

    private function protocol(Patient $patient, User $doctor): void
    {
        $prescription = new Prescription([
            'title' => 'Metabolic and cardiovascular longevity protocol',
            'notes' => 'Indian vegetarian diet plan with higher protein. Review labs every 4 months.',
            'starts_on' => now()->subDays(240)->toDateString(),
        ]);
        $prescription->patient_id = $patient->id;
        $prescription->prescribed_by = $doctor->id;
        $prescription->save();

        $items = [
            [ProtocolItemType::Medication, 'Metformin', '500 mg', 'After dinner.', ProtocolFrequency::Daily],
            [ProtocolItemType::Supplement, 'Vitamin D3', '60,000 IU', 'Once a week with milk or a fatty meal.', ProtocolFrequency::Weekly],
            [ProtocolItemType::Supplement, 'Methylcobalamin (B12)', '1500 mcg', 'Take in the morning.', ProtocolFrequency::Daily],
            [ProtocolItemType::Supplement, 'Algal omega-3 (vegetarian DHA/EPA)', '1 g', 'Take with lunch.', ProtocolFrequency::Daily],
            [ProtocolItemType::Supplement, 'Magnesium glycinate', '300 mg', 'Take at bedtime.', ProtocolFrequency::Daily],
            [ProtocolItemType::Nutrition, 'High-protein vegetarian diet', null, "Aim for 80 to 90 g of protein a day: dal, paneer, curd, sprouts, tofu and whey.\nSwap white rice and maida for millets (jowar, bajra, ragi).", ProtocolFrequency::Daily],
            [ProtocolItemType::Nutrition, 'Early dinner', null, 'Finish dinner by 8 pm.', ProtocolFrequency::Daily],
            [ProtocolItemType::Exercise, 'Brisk walk after dinner', null, '20 minutes. Helps blunt the post-meal glucose rise.', ProtocolFrequency::Daily],
            [ProtocolItemType::Exercise, 'Strength training', null, '3 full-body sessions a week, 45 minutes each.', ProtocolFrequency::Weekly],
            [ProtocolItemType::SampleDietPlan, 'Sample vegetarian day', null, "Breakfast: moong dal chilla with curd.\nLunch: 2 jowar rotis, dal, sabzi, salad.\nSnack: roasted chana or paneer.\nDinner by 8 pm: tofu or paneer with vegetables and a small bowl of dal.", ProtocolFrequency::AsNeeded],
            [ProtocolItemType::Therapy, 'Red light', '15 minutes', 'At the clinic.', ProtocolFrequency::Weekly],
            [ProtocolItemType::Therapy, 'FIR sauna', '30 minutes', 'Drink water before and after.', ProtocolFrequency::Weekly],
            [ProtocolItemType::Therapy, 'HBOT', '60 minutes', 'Course of 10 sessions, at the clinic.', ProtocolFrequency::Weekly],
        ];

        foreach ($items as $order => [$type, $name, $dosage, $instructions, $frequency]) {
            $item = new ProtocolItem([
                'type' => $type, 'name' => $name, 'dosage' => $dosage,
                'instructions' => $instructions, 'frequency' => $frequency,
            ]);
            $item->prescription_id = $prescription->id;
            $item->sort_order = $order;
            $item->save();
        }
    }

    private function appointments(Patient $patient, User $doctor): void
    {
        // Times are stored in UTC: 04:30 UTC is 10:00 am IST.
        $visits = [
            [-250, AppointmentType::GeneralVisit, AppointmentStatus::Completed, 'Initial longevity assessment'],
            [-120, AppointmentType::GeneralVisit, AppointmentStatus::Completed, 'Four-month review'],
            [-10, AppointmentType::GeneralVisit, AppointmentStatus::Completed, 'Results discussion'],
            [9, AppointmentType::GeneralVisit, null, 'Follow-up consultation'],
            [16, AppointmentType::RedLightTherapy, null, 'Red light therapy session'],
        ];

        foreach ($visits as [$offset, $type, $status, $reason]) {
            $start = now('UTC')->addDays($offset)->setTime(4, 30);
            $appointment = new Appointment([
                'type' => $type,
                'start_time' => $start,
                'end_time' => $start->copy()->addMinutes(30),
                'reason' => $reason,
            ]);
            $appointment->patient_id = $patient->id;
            $appointment->doctor_id = $doctor->id;
            $appointment->created_by = $doctor->id;
            if ($status !== null) {
                $appointment->status = $status;
            }
            $appointment->save();
        }
    }
}
