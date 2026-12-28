<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\AppException;
use DateTimeImmutable;

/**
 * Reusable server-side input validation helpers.
 */
class Validator
{
    public static function requireString(
        array $data,
        string $field,
        array &$errors,
        int $min = 1,
        int $max = 255,
        ?string $label = null
    ): string {
        $label ??= ucfirst(str_replace('_', ' ', $field));
        $value = isset($data[$field]) && is_scalar($data[$field]) ? trim((string) $data[$field]) : '';

        if ($value === '') {
            $errors[$field] = "{$label} is required.";
            return '';
        }

        $length = mb_strlen($value, 'UTF-8');
        if ($length < $min) {
            $errors[$field] = "{$label} must be at least {$min} characters.";
        } elseif ($length > $max) {
            $errors[$field] = "{$label} must not exceed {$max} characters.";
        }

        return $value;
    }

    public static function optionalString(
        array $data,
        string $field,
        array &$errors,
        int $max = 2000,
        ?string $label = null
    ): ?string {
        if (!array_key_exists($field, $data) || $data[$field] === null) {
            return null;
        }

        $label ??= ucfirst(str_replace('_', ' ', $field));
        if (!is_scalar($data[$field])) {
            $errors[$field] = "{$label} must be a string.";
            return null;
        }

        $value = trim((string) $data[$field]);
        if ($value === '') {
            return null;
        }

        if (mb_strlen($value, 'UTF-8') > $max) {
            $errors[$field] = "{$label} must not exceed {$max} characters.";
        }

        return $value;
    }

    public static function requireEmail(array $data, string $field, array &$errors): string
    {
        $email = self::requireString($data, $field, $errors, 5, 191, 'Email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[$field] = 'Please provide a valid email address.';
        }
        return strtolower($email);
    }

    public static function requirePassword(array $data, string $field, array &$errors, int $min = 8): string
    {
        $raw = isset($data[$field]) && is_string($data[$field]) ? $data[$field] : '';
        if ($raw === '') {
            $errors[$field] = 'Password is required.';
            return '';
        }
        if (strlen($raw) < $min) {
            $errors[$field] = "Password must be at least {$min} characters long.";
        } elseif (strlen($raw) > 128) {
            $errors[$field] = 'Password must not exceed 128 characters.';
        }
        return $raw;
    }

    public static function requireInt(
        array $data,
        string $field,
        array &$errors,
        int $min = 1,
        ?int $max = null,
        ?string $label = null
    ): int {
        $label ??= ucfirst(str_replace('_', ' ', $field));
        if (!isset($data[$field]) || filter_var($data[$field], FILTER_VALIDATE_INT) === false) {
            $errors[$field] = "{$label} must be a valid integer.";
            return 0;
        }

        $value = (int) $data[$field];
        if ($value < $min) {
            $errors[$field] = "{$label} must be at least {$min}.";
        } elseif ($max !== null && $value > $max) {
            $errors[$field] = "{$label} must not exceed {$max}.";
        }
        return $value;
    }

    public static function requireDecimal(
        array $data,
        string $field,
        array &$errors,
        float $min = 0.01,
        ?float $max = null,
        ?string $label = null
    ): float {
        $label ??= ucfirst(str_replace('_', ' ', $field));
        if (!isset($data[$field]) || !is_numeric($data[$field])) {
            $errors[$field] = "{$label} must be a valid number.";
            return 0.0;
        }

        $value = round((float) $data[$field], 2);
        if ($value < $min) {
            $errors[$field] = "{$label} must be at least {$min}.";
        } elseif ($max !== null && $value > $max) {
            $errors[$field] = "{$label} must not exceed {$max}.";
        }
        return $value;
    }

    public static function requireEnum(
        array $data,
        string $field,
        array $allowed,
        array &$errors,
        ?string $label = null
    ): string {
        $label ??= ucfirst(str_replace('_', ' ', $field));
        $value = isset($data[$field]) && is_scalar($data[$field]) ? trim((string) $data[$field]) : '';
        if (!in_array($value, $allowed, true)) {
            $errors[$field] = "{$label} must be one of: " . implode(', ', $allowed) . '.';
        }
        return $value;
    }

    public static function requireDate(
        array $data,
        string $field,
        array &$errors,
        ?string $label = null
    ): ?DateTimeImmutable {
        $label ??= ucfirst(str_replace('_', ' ', $field));
        $raw = isset($data[$field]) && is_scalar($data[$field]) ? trim((string) $data[$field]) : '';
        if ($raw === '') {
            $errors[$field] = "{$label} is required (YYYY-MM-DD).";
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        $lastErrors = DateTimeImmutable::getLastErrors();
        if (
            !$date ||
            $date->format('Y-m-d') !== $raw ||
            ($lastErrors !== false && ($lastErrors['warning_count'] > 0 || $lastErrors['error_count'] > 0))
        ) {
            $errors[$field] = "{$label} must be a valid date in YYYY-MM-DD format.";
            return null;
        }

        return $date;
    }

    public static function requireIntArray(
        array $data,
        string $field,
        array &$errors,
        bool $allowEmpty = true
    ): array {
        if (!array_key_exists($field, $data) || !is_array($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' must be an array of IDs.';
            return [];
        }

        $ids = [];
        foreach ($data[$field] as $item) {
            if (filter_var($item, FILTER_VALIDATE_INT) === false || (int) $item < 1) {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' must contain only positive integer IDs.';
                return [];
            }
            $ids[] = (int) $item;
        }

        $ids = array_values(array_unique($ids));
        if (!$allowEmpty && $ids === []) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' cannot be empty.';
        }

        return $ids;
    }

    public static function assertNoErrors(array $errors, string $message = 'Validation failed.'): void
    {
        if ($errors !== []) {
            throw AppException::validation($message, $errors);
        }
    }
}
