<?php

declare(strict_types=1);

namespace App;

/**
 * Small, dependency-free validation helper.
 * Accumulates human-readable error messages keyed by field name.
 *
 *   $v = new Validator($_POST);
 *   $v->required('email')->email('email');
 *   if ($v->fails()) { ... $v->errors() ... }
 */
final class Validator
{
    private array $data;
    /** @var array<string, string> field => first error message */
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function value(string $field): string
    {
        return trim((string) ($this->data[$field] ?? ''));
    }

    private function fail(string $field, string $message): void
    {
        // Keep only the first error per field.
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function required(string $field, string $label = null): self
    {
        if ($this->value($field) === '') {
            $this->fail($field, ($label ?? ucfirst($field)) . ' is required.');
        }
        return $this;
    }

    public function min(string $field, int $len, string $label = null): self
    {
        $val = $this->value($field);
        if ($val !== '' && mb_strlen($val) < $len) {
            $this->fail($field, ($label ?? ucfirst($field)) . " must be at least {$len} characters.");
        }
        return $this;
    }

    public function max(string $field, int $len, string $label = null): self
    {
        $val = $this->value($field);
        if ($val !== '' && mb_strlen($val) > $len) {
            $this->fail($field, ($label ?? ucfirst($field)) . " must be no more than {$len} characters.");
        }
        return $this;
    }

    public function email(string $field, string $label = null): self
    {
        $val = $this->value($field);
        if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $this->fail($field, 'Please enter a valid ' . strtolower($label ?? 'email address') . '.');
        }
        return $this;
    }

    /** Assert that two fields match (e.g. password confirmation). */
    public function matches(string $field, string $other, string $label = null): self
    {
        if ($this->value($field) !== $this->value($other)) {
            $this->fail($field, ($label ?? 'The fields') . ' do not match.');
        }
        return $this;
    }

    /** Value must be one of the allowed options. */
    public function in(string $field, array $allowed, string $label = null): self
    {
        $val = $this->value($field);
        if ($val !== '' && !in_array($val, $allowed, true)) {
            $this->fail($field, 'Please choose a valid ' . strtolower($label ?? $field) . '.');
        }
        return $this;
    }

    /** Value must be a number; optionally greater than $min and at most $max. */
    public function numeric(string $field, ?float $min = null, ?float $max = null, string $label = null): self
    {
        $raw = str_replace(',', '', $this->value($field));
        $lbl = $label ?? ucfirst($field);
        if ($raw === '') {
            return $this;
        }
        if (!is_numeric($raw)) {
            $this->fail($field, "{$lbl} must be a number.");
            return $this;
        }
        $num = (float) $raw;
        if ($min !== null && $num <= $min) {
            $this->fail($field, "{$lbl} must be greater than " . rtrim(rtrim(number_format($min, 2), '0'), '.') . '.');
        } elseif ($max !== null && $num > $max) {
            $this->fail($field, "{$lbl} is too large.");
        }
        return $this;
    }

    /** Value must be a valid date in the given format, and (optionally) not in the future. */
    public function date(string $field, string $format = 'Y-m-d', bool $notFuture = false, string $label = null): self
    {
        $val = $this->value($field);
        $lbl = $label ?? ucfirst($field);
        if ($val === '') {
            return $this;
        }
        $dt = \DateTime::createFromFormat($format, $val);
        $valid = $dt && $dt->format($format) === $val;
        if (!$valid) {
            $this->fail($field, "Please enter a valid {$lbl}.");
            return $this;
        }
        if ($notFuture && $dt > new \DateTime('today 23:59:59')) {
            $this->fail($field, "{$lbl} cannot be in the future.");
        }
        return $this;
    }

    /** Register a custom failure for a field (used for DB-level checks). */
    public function addError(string $field, string $message): self
    {
        $this->fail($field, $message);
        return $this;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
