<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Immutable, data-only form definition. Only trusted server code registers definitions. */
final class DashboardFormDefinition
{
    private const FIELD_TYPES = ['text','textarea','email','tel','number','date','select','checkbox','group'];

    /** @param list<array<string,mixed>> $fields @param list<array{id:string,title:string}> $steps */
    private function __construct(
        public readonly string $id,
        public readonly int $version,
        public readonly string $product,
        public readonly string $title,
        public readonly string $permission,
        public readonly ?string $entitlement,
        public readonly array $fields,
        public readonly array $steps,
        public readonly bool $supportsDrafts
    ) {
    }

    /** @param array<string,mixed> $input */
    public static function fromArray(array $input): self
    {
        self::assertAllowedKeys($input, ['id','version','product','title','permission','entitlement','fields','steps','supports_drafts'], 'Form definition');
        if (isset($input['supports_drafts']) && !is_bool($input['supports_drafts'])) {
            throw new \InvalidArgumentException('Draft capability must be a boolean.');
        }
        $id = $input['id'] ?? null;
        $version = $input['version'] ?? 1;
        $product = $input['product'] ?? null;
        $title = $input['title'] ?? null;
        $permission = $input['permission'] ?? null;
        $fields = $input['fields'] ?? null;
        $entitlement = $input['entitlement'] ?? null;
        $steps = $input['steps'] ?? [];
        if (!is_int($version) || $version < 1 || $version > 65535
            || !is_string($id) || preg_match('/^[a-z][a-z0-9_-]{1,48}$/', $id) !== 1
            || !is_string($product) || preg_match('/^[a-z][a-z0-9-]{1,48}$/', $product) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 120
            || !is_string($permission) || preg_match('/^[a-z][a-z0-9._-]{1,119}$/', $permission) !== 1
            || ($entitlement !== null && (!is_string($entitlement) || preg_match('/^[a-z][a-z0-9._-]{1,119}$/', $entitlement) !== 1))
            || !is_array($fields) || count($fields) < 1 || count($fields) > 80
            || !is_array($steps) || count($steps) > 20) {
            throw new \InvalidArgumentException('Form definition metadata is invalid.');
        }

        $stepIds = [];
        $normalSteps = [];
        foreach ($steps as $step) {
            if (is_array($step)) self::assertAllowedKeys($step, ['id','title'], 'Form step');
            if (!is_array($step) || !self::validIdentifier($step['id'] ?? null)
                || !is_string($step['title'] ?? null) || trim($step['title']) === '' || mb_strlen($step['title']) > 100
                || isset($stepIds[$step['id']])) {
                throw new \InvalidArgumentException('Form step definition is invalid.');
            }
            $stepIds[$step['id']] = true;
            $normalSteps[] = ['id' => $step['id'], 'title' => trim($step['title'])];
        }

        $fieldIds = [];
        $normalFields = [];
        foreach ($fields as $field) {
            $normalFields[] = self::normaliseField($field, $fieldIds, $stepIds, 0);
        }
        if ($normalSteps !== []) {
            foreach ($normalFields as $field) {
                if (!isset($field['step'])) {
                    throw new \InvalidArgumentException('Every top-level field must belong to a step in a multi-step form.');
                }
            }
        }
        self::validateConditions($normalFields);
        if ($normalSteps !== []) {
            $stepOrder = array_flip(array_column($normalSteps, 'id'));
            $fieldSteps = [];
            foreach ($normalFields as $field) $fieldSteps[$field['name']] = $field['step'];
            foreach ($normalFields as $field) {
                $condition = $field['visible_when'] ?? null;
                if (is_array($condition) && isset($field['step'], $fieldSteps[$condition['field']])
                    && $stepOrder[$fieldSteps[$condition['field']]] > $stepOrder[$field['step']]) {
                    throw new \InvalidArgumentException('A field visibility condition cannot depend on a later form step.');
                }
            }
        }

        return new self($id, $version, $product, trim($title), $permission, $entitlement, $normalFields, $normalSteps, ($input['supports_drafts'] ?? false) === true);
    }

    /** @param array<string,bool> $ids @param array<string,bool> $stepIds */
    private static function normaliseField(mixed $field, array &$ids, array $stepIds, int $depth): array
    {
        if (is_array($field)) self::assertAllowedKeys($field, [
            'name','type','label','required','step','visible_when','min_length','max_length',
            'min','max','options','repeat','min_items','max_items','fields'
        ], 'Form field');
        if (!is_array($field) || !self::validIdentifier($field['name'] ?? null)
            || isset($ids[$field['name']]) || !in_array($field['type'] ?? null, self::FIELD_TYPES, true)
            || !is_string($field['label'] ?? null) || trim($field['label']) === '' || mb_strlen($field['label']) > 120) {
            throw new \InvalidArgumentException('Form field definition is invalid.');
        }
        if (isset($field['required']) && !is_bool($field['required'])) {
            throw new \InvalidArgumentException('Form field required flag must be a boolean.');
        }
        $ids[$field['name']] = true;
        $type = $field['type'];
        if (isset($field['repeat']) && !is_bool($field['repeat'])) {
            throw new \InvalidArgumentException('Repeating group flag must be a boolean.');
        }
        if (($type !== 'number' && (isset($field['min']) || isset($field['max'])))
            || (!in_array($type, ['text','textarea','email','tel','date','select'], true)
                && (isset($field['min_length']) || isset($field['max_length'])))
            || ($type !== 'select' && isset($field['options']))
            || ($type !== 'group' && (isset($field['repeat']) || isset($field['min_items']) || isset($field['max_items']) || isset($field['fields'])))) {
            throw new \InvalidArgumentException('Field constraints do not match the declared field type.');
        }
        $normal = ['name' => $field['name'], 'type' => $type, 'label' => trim($field['label']), 'required' => ($field['required'] ?? false) === true];

        if (isset($field['step'])) {
            if (!is_string($field['step']) || !isset($stepIds[$field['step']])) {
                throw new \InvalidArgumentException('Form field references an unknown step.');
            }
            $normal['step'] = $field['step'];
        }
        if (isset($field['visible_when'])) {
            $condition = $field['visible_when'];
            if (is_array($condition)) self::assertAllowedKeys($condition, ['field','operator','value'], 'Visibility condition');
            if (!is_array($condition) || !self::validIdentifier($condition['field'] ?? null)
                || !in_array($condition['operator'] ?? null, ['equals','not_equals','is_empty','not_empty'], true)
                || (isset($condition['value']) && !is_scalar($condition['value']))) {
                throw new \InvalidArgumentException('Form visibility condition is invalid.');
            }
            if (in_array($condition['operator'], ['equals','not_equals'], true) && !array_key_exists('value', $condition)) {
                throw new \InvalidArgumentException('Form visibility condition requires a comparison value.');
            }
            $normal['visible_when'] = $condition;
        }

        foreach (['min_length','max_length'] as $key) {
            if (isset($field[$key])) {
                $value = filter_var($field[$key], FILTER_VALIDATE_INT);
                if ($value === false || $value < 0 || ($key === 'max_length' && $value > 10000)) {
                    throw new \InvalidArgumentException('Form field length constraint is invalid.');
                }
                $normal[$key] = $value;
            }
        }
        foreach (['min','max'] as $key) {
            if (isset($field[$key])) {
                if (!is_numeric($field[$key]) || !is_finite((float) $field[$key])) {
                    throw new \InvalidArgumentException('Form field numeric constraint is invalid.');
                }
                $normal[$key] = (float) $field[$key];
            }
        }
        if (isset($normal['min_length'], $normal['max_length']) && $normal['min_length'] > $normal['max_length']) {
            throw new \InvalidArgumentException('Form field length range is invalid.');
        }
        if (isset($normal['min'], $normal['max']) && $normal['min'] > $normal['max']) {
            throw new \InvalidArgumentException('Form field numeric range is invalid.');
        }

        if ($type === 'select') {
            $options = $field['options'] ?? null;
            if (!is_array($options) || count($options) < 1 || count($options) > 100) {
                throw new \InvalidArgumentException('Select fields require a bounded option list.');
            }
            $seen = [];
            $normal['options'] = [];
            foreach ($options as $option) {
                if (is_array($option)) self::assertAllowedKeys($option, ['value','label'], 'Select option');
                if (!is_array($option) || !is_scalar($option['value'] ?? null)
                    || !is_string($option['label'] ?? null) || trim($option['label']) === ''
                    || strlen((string) $option['value']) > 100 || isset($seen[(string) $option['value']])) {
                    throw new \InvalidArgumentException('Select option is invalid.');
                }
                $seen[(string) $option['value']] = true;
                $normal['options'][] = ['value' => (string) $option['value'], 'label' => trim($option['label'])];
            }
        }

        if ($type === 'group') {
            if ($depth > 0 || ($field['repeat'] ?? false) !== true
                || !is_array($field['fields'] ?? null) || count($field['fields']) < 1 || count($field['fields']) > 30) {
                throw new \InvalidArgumentException('Repeating groups must contain 1-30 fields and cannot be nested.');
            }
            $minItems = filter_var($field['min_items'] ?? (($field['required'] ?? false) ? 1 : 0), FILTER_VALIDATE_INT);
            $maxItems = filter_var($field['max_items'] ?? 10, FILTER_VALIDATE_INT);
            if ($minItems === false || $maxItems === false || $minItems < 0 || $maxItems < 1 || $maxItems > 50 || $minItems > $maxItems || (($field['required'] ?? false) && $minItems < 1)) {
                throw new \InvalidArgumentException('Repeating group limits are invalid.');
            }
            $normal['repeat'] = true;
            $normal['min_items'] = $minItems;
            $normal['max_items'] = $maxItems;
            $normal['fields'] = [];
            $childIds = [];
            foreach ($field['fields'] as $child) {
                $normal['fields'][] = self::normaliseField($child, $childIds, $stepIds, $depth + 1);
            }
        }
        return $normal;
    }

    /** @param list<array<string,mixed>> $fields */
    private static function validateConditions(array $fields): void
    {
        $ids = array_fill_keys(array_column($fields, 'name'), true);
        foreach ($fields as $field) {
            $condition = $field['visible_when'] ?? null;
            if (is_array($condition) && (!isset($ids[$condition['field']]) || $condition['field'] === $field['name'])) {
                throw new \InvalidArgumentException('Form visibility condition references an unknown or self field.');
            }
            if ($field['type'] === 'group') self::validateConditions($field['fields']);
        }
    }

    /** @param array<string,mixed> $value @param list<string> $allowed */
    private static function assertAllowedKeys(array $value, array $allowed, string $label): void
    {
        foreach (array_keys($value) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new \InvalidArgumentException($label . ' contains an unsupported property.');
            }
        }
    }


    /** Safe client-facing schema; contains no executable callbacks or classes. */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'product' => $this->product,
            'title' => $this->title,
            'permission' => $this->permission,
            'entitlement' => $this->entitlement,
            'fields' => $this->fields,
            'steps' => $this->steps,
            'supports_drafts' => $this->supportsDrafts,
        ];
    }

    private static function validIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-z][a-z0-9_]{0,48}$/', $value) === 1;
    }
}
