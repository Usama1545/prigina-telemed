<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Fills in report fields that older second opinion reports were saved
 * without (fields added to the report later), from the report's appointment,
 * patient and doctor. Only absent or empty fields are filled; nothing is
 * written back to Firestore.
 */
class ReportFields
{
    public function __construct(private FirestoreService $firestore) {}

    public function fill(array $report): array
    {
        $appointment = $this->firestore->find('appointments', $report['appointment_id'] ?? '') ?? [];
        $patient = $this->firestore->find('patients', $appointment['patientId'] ?? '') ?? [];
        $doctor = $this->firestore->find('doctors', $report['doctorId'] ?? '') ?? [];

        $report['id'] ??= Str::uuid()->toString();
        $report['report_number'] ??= 'RPT-'.now()->year.'-'.strtoupper(Str::random(6));

        $report['report_information'] = $this->fillMissing($report['report_information'] ?? [], [
            'report_number' => $report['report_number'],
            'report_date' => now()->format('Y-m-d'),
            'appointment_id' => $report['appointment_id'] ?? '',
            'case_id' => $report['appointment_id'] ?? '',
            'physician_name' => $doctor['name'] ?? '',
            'specialty' => $doctor['specializations'][0] ?? '',
            'country_of_practice' => $doctor['practiceCountry'] ?? '',
            'country' => $doctor['country_code'] ?? '',
        ]);

        $report['patient_information'] = $this->fillMissing($report['patient_information'] ?? [], [
            'patient_id' => $appointment['patientId'] ?? '',
            'patient_name' => $appointment['patientName'] ?? ($patient['name'] ?? ''),
            'age' => $patient['age'] ?? patient_age($patient['dob'] ?? null),
            'gender' => $patient['gender'] ?? '',
            'primary_concern' => $appointment['symptoms'] ?? '',
        ]);

        $report['certification'] = $this->fillMissing($report['certification'] ?? [], [
            'physician_name' => $doctor['name'] ?? '',
            'specialty' => $doctor['specializations'][0] ?? '',
            'signature_url' => $doctor['profilePicture'] ?? '',
            'certified_at' => null,
        ]);

        return $report;
    }

    /**
     * Fill only the keys that are absent or empty in $existing, leaving present values untouched.
     */
    private function fillMissing(array $existing, array $defaults): array
    {
        foreach ($defaults as $key => $default) {
            if (! array_key_exists($key, $existing) || $existing[$key] === null || $existing[$key] === '') {
                $existing[$key] = $default;
            }
        }

        return $existing;
    }
}
