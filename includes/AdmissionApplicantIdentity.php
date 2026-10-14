<?php

final class AdmissionApplicantIdentity
{
    public static function resolve(array $values, array $fields): array
    {
        $normalized = [];
        $normalizedFields = [];
        foreach ($values as $key => $value) {
            if (!is_array($value)) {
                $normalized[strtolower(trim((string)$key))] = trim((string)$value);
            }
        }
        foreach ($fields as $key => $field) {
            $normalizedFields[strtolower(trim((string)$key))] = $field;
        }

        return [
            'email' => self::pick($normalized, $normalizedFields, 'email', ['email', 'contact_email', 'student_email', 'applicant_email', 'email_address'], true),
            'name' => self::pick($normalized, $normalizedFields, null, ['full_name', 'fullname', 'student_name', 'applicant_name', 'name'], false),
            'program' => self::pick($normalized, $normalizedFields, null, ['program', 'program_title', 'technology', 'course', 'course_title', 'major'], false),
        ];
    }

    private static function pick(array $values, array $fields, ?string $requiredType, array $preferredNames, bool $allowFallback): string
    {
        foreach ($preferredNames as $name) {
            if (($values[$name] ?? '') !== ''
                && ($requiredType === null || !isset($fields[$name]) || self::matchesType($fields, $name, $requiredType))) {
                return $values[$name];
            }
        }
        if ($allowFallback) {
            foreach ($fields as $name => $field) {
                if (($values[$name] ?? '') !== '' && self::matchesType($fields, $name, $requiredType)) {
                    return $values[$name];
                }
            }
        }
        return '';
    }

    private static function matchesType(array $fields, string $name, ?string $requiredType): bool
    {
        return $requiredType === null || strtolower((string)($fields[$name]['field_type'] ?? '')) === $requiredType;
    }
}
