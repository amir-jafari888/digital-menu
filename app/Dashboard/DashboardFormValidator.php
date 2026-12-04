<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Server-authoritative validator for data-only dashboard form definitions. */
final class DashboardFormValidator
{
    /** @return array{valid:bool,values:array<string,mixed>,errors:array<string,string>} */
    public function validate(DashboardFormDefinition $definition, array $input, ?string $step = null, bool $allowIncomplete = false): array
    {
        $stepIndex = null;
        if ($step !== null) {
            foreach ($definition->steps as $index => $item) {
                if ($item['id'] === $step) { $stepIndex = $index; break; }
            }
            if ($stepIndex === null) throw new \InvalidArgumentException('Unknown form step.');
        }
        $known = [];
        $fieldStepIndexes = [];
        $stepIndexes = [];
        foreach ($definition->steps as $index => $item) $stepIndexes[$item['id']] = $index;
        foreach ($definition->fields as $field) {
            $known[$field['name']] = true;
            if (isset($field['step'], $stepIndexes[$field['step']])) {
                $fieldStepIndexes[$field['name']] = $stepIndexes[$field['step']];
            }
        }
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !isset($known[$key])) {
                throw new \InvalidArgumentException('Form contains an unknown field.');
            }
            // Previous-step values may be supplied as condition context. Future-step
            // values are rejected instead of being silently ignored.
            if ($stepIndex !== null && isset($fieldStepIndexes[$key]) && $fieldStepIndexes[$key] > $stepIndex) {
                throw new \InvalidArgumentException('Form contains a field from a later step.');
            }
        }

        $values = [];
        $errors = [];
        foreach ($definition->fields as $field) {
            if ($step !== null && isset($field['step']) && $field['step'] !== $step) continue;
            $name = $field['name'];
            $raw = $input[$name] ?? null;
            if (!$this->visible($field, $input)) {
                if ($raw !== null && $raw !== '' && $raw !== [] && $raw !== false) $errors[$name] = 'این فیلد در وضعیت فعلی فرم قابل ارسال نیست.';
                continue;
            }
            if ($field['type'] === 'group') {
                $groupResult = $this->validateGroup($field, $raw, $allowIncomplete);
                if (isset($groupResult['error'])) $errors[$name] = $groupResult['error'];
                else $values[$name] = $groupResult['value'];
                continue;
            }
            $result = $this->validateField($field, $raw, $allowIncomplete);
            if (isset($result['error'])) $errors[$name] = $result['error'];
            elseif ($result['present']) $values[$name] = $result['value'];
        }
        return ['valid' => $errors === [], 'values' => $values, 'errors' => $errors];
    }

    /** Validate a partial, not-yet-submittable draft without relaxing type or allowlist checks. */
    public function validateDraft(DashboardFormDefinition $definition, array $input): array
    {
        return $this->validate($definition, $input, null, true);
    }

    private function visible(array $field, array $input): bool
    {
        $condition = $field['visible_when'] ?? null;
        if (!is_array($condition)) return true;
        $actual = $input[$condition['field']] ?? null;
        return match ($condition['operator']) {
            'equals' => is_scalar($actual) && (string) $actual === (string) $condition['value'],
            'not_equals' => !is_scalar($actual) || (string) $actual !== (string) $condition['value'],
            'is_empty' => $actual === null || $actual === '' || $actual === [],
            'not_empty' => !($actual === null || $actual === '' || $actual === []),
            default => false,
        };
    }

    private function validateGroup(array $field, mixed $raw, bool $allowIncomplete = false): array
    {
        if ($raw === null && $allowIncomplete) $raw = [];
        if (!is_array($raw) || !array_is_list($raw)) return ['error' => 'ساختار گروه تکرارشونده معتبر نیست.'];
        $count = count($raw);
        if ((!$allowIncomplete && $count < $field['min_items']) || $count > $field['max_items']) return ['error' => 'تعداد موارد گروه خارج از محدوده مجاز است.'];
        $result = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) return ['error' => 'یکی از موارد گروه معتبر نیست.'];
            $known = array_column($field['fields'], 'name');
            foreach (array_keys($item) as $key) {
                if (!is_string($key) || !in_array($key, $known, true)) return ['error' => 'گروه شامل فیلد ناشناخته است.'];
            }
            $normal = [];
            foreach ($field['fields'] as $child) {
                if (!$this->visible($child, $item)) {
                    if (isset($item[$child['name']]) && $item[$child['name']] !== '' && $item[$child['name']] !== null) return ['error' => 'فیلد شرطی گروه در وضعیت فعلی قابل ارسال نیست.'];
                    continue;
                }
                $validated = $this->validateField($child, $item[$child['name']] ?? null, $allowIncomplete);
                if (isset($validated['error'])) return ['error' => 'مورد ' . ($index + 1) . ': ' . $validated['error']];
                if ($validated['present']) $normal[$child['name']] = $validated['value'];
            }
            $result[] = $normal;
        }
        return ['value' => $result];
    }

    private function validateField(array $field, mixed $raw, bool $allowIncomplete = false): array
    {
        $type = $field['type'];
        if ($type === 'checkbox') {
            if (!is_bool($raw) && !in_array($raw, [0, 1, '0', '1', null], true)) return ['error' => 'مقدار گزینه معتبر نیست.'];
            $value = in_array($raw, [true, 1, '1'], true);
            if (!$allowIncomplete && ($field['required'] ?? false) && !$value) return ['error' => 'این گزینه باید فعال باشد.'];
            return ['present' => true, 'value' => $value];
        }
        if ($raw === null || $raw === '') return (!$allowIncomplete && ($field['required'] ?? false)) ? ['error' => 'تکمیل این فیلد الزامی است.'] : ['present' => false];
        if (!is_scalar($raw)) return ['error' => 'نوع مقدار فیلد معتبر نیست.'];

        $value = trim((string) $raw);
        if ($value === '') return ($field['required'] ?? false) ? ['error' => 'تکمیل این فیلد الزامی است.'] : ['present' => false];
        if (in_array($type, ['text','textarea','email','tel','date','select'], true)) {
            $length = mb_strlen($value);
            $hardMax = match ($type) {
                'textarea' => 10000,
                'email' => 254,
                'tel' => 32,
                'date' => 10,
                'select' => 100,
                default => 2000,
            };
            $max = min((int) ($field['max_length'] ?? $hardMax), $hardMax);
            $min = (int) ($field['min_length'] ?? 0);
            if ($length < $min) return ['error' => 'مقدار کوتاه‌تر از حد مجاز است.'];
            if ($length > $max) return ['error' => 'مقدار طولانی‌تر از حد مجاز است.'];
            if ($type === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) return ['error' => 'نشانی ایمیل معتبر نیست.'];
            if ($type === 'tel' && preg_match('/^[0-9+() .-]{3,32}$/u', $value) !== 1) return ['error' => 'شماره تماس معتبر نیست.'];
            if ($type === 'date') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) return ['error' => 'تاریخ معتبر نیست.'];
            }
            if ($type === 'select') {
                $allowed = array_map(static fn (array $option): string => $option['value'], $field['options']);
                if (!in_array($value, $allowed, true)) return ['error' => 'گزینه انتخاب‌شده معتبر نیست.'];
            }
            return ['present' => true, 'value' => $value];
        }
        if ($type === 'number') {
            if (!is_numeric($raw)) return ['error' => 'مقدار باید عددی باشد.'];
            $number = (float) $raw;
            if (!is_finite($number)) return ['error' => 'مقدار عددی معتبر نیست.'];
            if (isset($field['min']) && $number < $field['min']) return ['error' => 'مقدار کمتر از حد مجاز است.'];
            if (isset($field['max']) && $number > $field['max']) return ['error' => 'مقدار بیشتر از حد مجاز است.'];
            return ['present' => true, 'value' => $number];
        }
        return ['error' => 'نوع فیلد پشتیبانی نمی‌شود.'];
    }
}
