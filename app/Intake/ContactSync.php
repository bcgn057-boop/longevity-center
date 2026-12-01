<?php

namespace App\Intake;

use App\Models\EmergencyContact;
use App\Models\Patient;

/**
 * Keeps the patient's phone and first emergency contact (Overview) in step
 * with the same answers on the intake form, whichever one was edited.
 */
class ContactSync
{
    private const PHONE = '/^\+[1-9]\d{6,14}$/';

    /**
     * Copy the intake answers onto the patient record.
     *
     * @param  array<string, mixed>|null  $demographics
     */
    public function toPatient(Patient $patient, ?array $demographics): void
    {
        $demographics ??= [];
        $phone = $demographics['phone'] ?? null;

        if (is_string($phone) && preg_match(self::PHONE, $phone) && $phone !== $patient->phone) {
            $patient->forceFill(['phone' => $phone])->save();
        }

        $name = trim((string) ($demographics['emergency_name'] ?? ''));
        $relationship = $demographics['emergency_relationship'] ?? null;
        $contactPhone = $demographics['emergency_phone'] ?? null;

        // The contact record needs all three, so a half-filled form is left alone.
        if ($name === '' || ! is_string($relationship) || ! is_string($contactPhone) || ! preg_match(self::PHONE, $contactPhone)) {
            return;
        }

        $contact = $patient->emergencyContacts()->first() ?? new EmergencyContact(['patient_id' => $patient->id]);
        $contact->patient_id = $patient->id;
        $contact->fill(['name' => mb_substr($name, 0, 100), 'relationship' => $relationship, 'phone' => $contactPhone]);

        if ($contact->isDirty() || ! $contact->exists) {
            $contact->save();
        }
    }

    /**
     * Copy the patient record onto their open intake form, so the answers
     * start from (and follow) what is on file.
     */
    public function toIntake(Patient $patient): void
    {
        $form = $patient->intakeForms()->open()->first();

        if ($form === null) {
            return;
        }

        $contact = $patient->emergencyContacts()->first();
        $answers = $form->demographics ?? [];

        $values = [
            'phone' => $patient->phone,
            'emergency_name' => $contact?->name,
            'emergency_relationship' => $contact?->relationship,
            'emergency_phone' => $contact?->phone,
        ];

        $relationships = array_column(IntakeSchema::RELATIONSHIPS, 'value');

        foreach ($values as $key => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }

            // The intake dropdown only holds the listed relationships.
            if ($key === 'emergency_relationship' && ! in_array($value, $relationships, true)) {
                continue;
            }

            $answers[$key] = $value;
        }

        if ($answers !== ($form->demographics ?? [])) {
            $form->forceFill(['demographics' => $answers])->saveQuietly(); // copied from the record, not answered
        }
    }
}
