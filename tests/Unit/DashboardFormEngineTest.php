<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, (string) $error . PHP_EOL);
    exit(1);
});

use App\Dashboard\DashboardFormDefinition;
use App\Dashboard\DashboardFormRegistry;
use App\Dashboard\DashboardFormValidator;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$throws = static function (callable $callback, string $message): void {
    try { $callback(); } catch (InvalidArgumentException) { return; }
    throw new RuntimeException($message);
};

$definition = DashboardFormDefinition::fromArray([
    'id' => 'student-enrollment',
    'product' => 'education-management',
    'title' => 'ثبت‌نام هنرجو',
    'permission' => 'education.students.manage',
    'supports_drafts' => true,
    'steps' => [
        ['id' => 'profile', 'title' => 'اطلاعات پایه'],
        ['id' => 'details', 'title' => 'جزئیات'],
    ],
    'fields' => [
        ['name' => 'full_name', 'type' => 'text', 'label' => 'نام', 'required' => true, 'step' => 'profile', 'max_length' => 120],
        ['name' => 'email', 'type' => 'email', 'label' => 'ایمیل', 'required' => false, 'step' => 'profile'],
        ['name' => 'has_guardian', 'type' => 'checkbox', 'label' => 'دارای سرپرست', 'step' => 'details'],
        ['name' => 'guardian_name', 'type' => 'text', 'label' => 'نام سرپرست', 'required' => true, 'step' => 'details', 'visible_when' => ['field' => 'has_guardian', 'operator' => 'equals', 'value' => true]],
        ['name' => 'course', 'type' => 'select', 'label' => 'دوره', 'required' => true, 'step' => 'details', 'options' => [
            ['value' => 'web', 'label' => 'طراحی وب'],
            ['value' => 'math', 'label' => 'ریاضی'],
        ]],
        ['name' => 'contacts', 'type' => 'group', 'label' => 'راه‌های تماس', 'step' => 'details', 'repeat' => true, 'min_items' => 1, 'max_items' => 3, 'fields' => [
            ['name' => 'kind', 'type' => 'select', 'label' => 'نوع', 'required' => true, 'options' => [
                ['value' => 'phone', 'label' => 'تلفن'],
                ['value' => 'email', 'label' => 'ایمیل'],
            ]],
            ['name' => 'value', 'type' => 'text', 'label' => 'مقدار', 'required' => true, 'max_length' => 100],
        ]],
    ],
]);

$validator = new DashboardFormValidator();
$profile = $validator->validate($definition, ['full_name' => 'آزمایش', 'email' => 'bad-email'], 'profile');
$assert(!$profile['valid'] && isset($profile['errors']['email']), 'Email format must be validated on the server.');

$throws(static fn () => $validator->validate($definition, ['full_name' => 'نام', 'course' => 'web'], 'profile'),
    'A multi-step submission must reject values belonging to a later step.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'unsafe-props', 'product' => 'education-management', 'title' => 'Unsafe',
    'permission' => 'education.students.manage', 'client_callback' => 'run',
    'fields' => [['name' => 'x', 'type' => 'text', 'label' => 'X']],
]), 'Unknown form definition properties must be rejected.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'unsafe-field', 'product' => 'education-management', 'title' => 'Unsafe',
    'permission' => 'education.students.manage',
    'fields' => [['name' => 'x', 'type' => 'text', 'label' => 'X', 'on_change' => 'execute']],
]), 'Unknown field properties must be rejected.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'invalid-constraint', 'product' => 'education-management', 'title' => 'Invalid',
    'permission' => 'education.students.manage',
    'fields' => [['name' => 'x', 'type' => 'text', 'label' => 'X', 'min' => 1]],
]), 'Numeric constraints must not be accepted on text fields.');

$partialDraft = $validator->validateDraft($definition, ['full_name' => 'پیش‌نویس']);
$assert($partialDraft['valid'] && $partialDraft['values']['full_name'] === 'پیش‌نویس', 'Draft validation must allow incomplete required fields.');
$invalidDraft = $validator->validateDraft($definition, ['full_name' => 'پیش‌نویس', 'email' => 'not-an-email']);
$assert(!$invalidDraft['valid'] && isset($invalidDraft['errors']['email']), 'Draft validation must still enforce field formats.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'future-condition', 'product' => 'education-management', 'title' => 'Future condition',
    'permission' => 'education.students.manage',
    'steps' => [['id' => 'first', 'title' => 'First'], ['id' => 'second', 'title' => 'Second']],
    'fields' => [
        ['name' => 'first_value', 'type' => 'text', 'label' => 'First', 'step' => 'first', 'visible_when' => ['field' => 'second_value', 'operator' => 'equals', 'value' => true]],
        ['name' => 'second_value', 'type' => 'checkbox', 'label' => 'Second', 'step' => 'second'],
    ],
]), 'A form step must not depend on a value from a later step.');
$blankRequired = $validator->validate($definition, ['full_name' => '   '], 'profile');
$assert(!$blankRequired['valid'] && isset($blankRequired['errors']['full_name']), 'Whitespace-only required values must be rejected.');
$details = $validator->validate($definition, [
    'has_guardian' => true,
    'guardian_name' => 'سرپرست',
    'course' => 'web',
    'contacts' => [['kind' => 'phone', 'value' => '09120000000']],
], 'details');
$assert($details['valid'] && $details['values']['contacts'][0]['kind'] === 'phone', 'Valid conditional and repeating-group values must pass.');
$hidden = $validator->validate($definition, [
    'has_guardian' => false,
    'guardian_name' => 'tampered',
    'course' => 'web',
    'contacts' => [['kind' => 'phone', 'value' => '09120000000']],
], 'details');
$assert(!$hidden['valid'] && isset($hidden['errors']['guardian_name']), 'Hidden conditional fields must reject tampered values.');
$badOption = $validator->validate($definition, [
    'has_guardian' => false,
    'course' => 'admin',
    'contacts' => [['kind' => 'phone', 'value' => '09120000000']],
], 'details');
$assert(!$badOption['valid'] && isset($badOption['errors']['course']), 'Select values must be checked against server options.');
$badGroup = $validator->validate($definition, [
    'has_guardian' => false,
    'course' => 'web',
    'contacts' => [['kind' => 'phone', 'value' => 'x'], ['kind' => 'phone', 'value' => 'y'], ['kind' => 'phone', 'value' => 'z'], ['kind' => 'phone', 'value' => 'overflow']],
], 'details');
$assert(!$badGroup['valid'] && isset($badGroup['errors']['contacts']), 'Repeating group maximum must be enforced.');
$unknown = false;
try { $validator->validate($definition, ['full_name' => 'x', 'is_admin' => true]); }
catch (InvalidArgumentException) { $unknown = true; }
$assert($unknown, 'Unknown fields must be rejected.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'required-empty-group', 'product' => 'education-management', 'title' => 'Required group',
    'permission' => 'education.students.manage',
    'fields' => [['name' => 'items', 'type' => 'group', 'label' => 'Items', 'required' => true, 'repeat' => true, 'min_items' => 0, 'fields' => [
        ['name' => 'value', 'type' => 'text', 'label' => 'Value'],
    ]]],
]), 'A required repeating group must have a minimum of one item.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'unsafe', 'product' => 'education-management', 'title' => 'Unsafe',
    'permission' => 'education.students.manage',
    'fields' => [['name' => 'x', 'type' => 'file', 'label' => 'File']],
]), 'Unregistered field types must be rejected.');

$actionRegistry = new \App\Dashboard\DashboardFormActionRegistry();
$handler = new class implements \App\Dashboard\DashboardFormActionHandlerInterface {
    public function create(\App\Core\TenantContext $context, array $values): array { return ['id' => 1]; }
    public function update(\App\Core\TenantContext $context, int $recordId, array $values): array { return ['id' => $recordId]; }
    public function delete(\App\Core\TenantContext $context, int $recordId): void {}
};
$actionRegistry->register('education-management', 'student-enrollment', $handler);
$assert($actionRegistry->get('education-management', 'student-enrollment') === $handler, 'Domain CRUD adapter must resolve only by exact product/form key.');
$missingHandler = false;
try { $actionRegistry->get('cafe-management', 'student-enrollment'); } catch (OutOfBoundsException) { $missingHandler = true; }
$assert($missingHandler, 'A form must not resolve an adapter registered for another product.');

$registry = new DashboardFormRegistry();
$registry->register($definition);
$assert($registry->get('education-management', 'student-enrollment') === $definition, 'Registry must return the registered definition.');
$assert(count($registry->forProduct('education-management')) === 1, 'Registry product lookup failed.');
$duplicate = false;
try { $registry->register($definition); } catch (LogicException) { $duplicate = true; }
$assert($duplicate, 'Duplicate form definitions must be rejected.');

$versionedDefinition = DashboardFormDefinition::fromArray([
    'id' => 'versioned-form', 'version' => 3, 'product' => 'education-management',
    'title' => 'Versioned', 'permission' => 'education.students.manage',
    'fields' => [['name' => 'value', 'type' => 'text', 'label' => 'Value']],
]);
$assert($versionedDefinition->version === 3 && $versionedDefinition->toArray()['version'] === 3, 'Form schema version must be explicit and serializable.');
$throws(static fn () => DashboardFormDefinition::fromArray([
    'id' => 'invalid-version', 'version' => '2', 'product' => 'education-management',
    'title' => 'Invalid', 'permission' => 'education.students.manage',
    'fields' => [['name' => 'value', 'type' => 'text', 'label' => 'Value']],
]), 'Form schema version must be a bounded integer.');

$publicSchema = $definition->toArray();
$assert($publicSchema['id'] === 'student-enrollment' && !isset($publicSchema['handler']), 'Client schema serialization must expose data only.');
$catalog = \App\Dashboard\DashboardFormCatalog::build();
$educationForms = $catalog['definitions']->forProduct('education-management');
$assert(count($educationForms) === 1 && $educationForms[0]->id === 'student-create', 'The first real product form must be registered server-side.');
$assert($educationForms[0]->supportsDrafts === false, 'Drafts must remain opt-in until the form data classification and product requirements explicitly enable them.');
$assert($educationForms[0]->entitlement === 'education.operations.enabled', 'Education form must require the product operations entitlement.');

$draftCipher = new \App\Dashboard\DashboardFormDraftCipher(str_repeat('test-key-', 5));
$sealedDraft = $draftCipher->encrypt('{"field":"value"}', 'tenant:product:branch:user:form:draft:1');
$assert($draftCipher->decrypt($sealedDraft['ciphertext'], $sealedDraft['nonce'], $sealedDraft['tag'], 'tenant:product:branch:user:form:draft:1') === '{"field":"value"}', 'Encrypted draft payload must round-trip.');
$rotatingCipher = new \App\Dashboard\DashboardFormDraftCipher([
    'legacy' => str_repeat('old-key-', 5),
    '2026-12' => str_repeat('new-key-', 5),
], '2026-12');
$newEnvelope = $rotatingCipher->encrypt('rotated payload', 'draft-owner-context');
$assert($newEnvelope['key_id'] === '2026-12', 'New drafts must use the active encryption key id.');
$assert($rotatingCipher->decrypt($sealedDraft['ciphertext'], $sealedDraft['nonce'], $sealedDraft['tag'], 'tenant:product:branch:user:form:draft:1', 'legacy') === '{"field":"value"}', 'A retained previous key must decrypt existing drafts.');
$assert($rotatingCipher->decrypt($newEnvelope['ciphertext'], $newEnvelope['nonce'], $newEnvelope['tag'], 'draft-owner-context', $newEnvelope['key_id']) === 'rotated payload', 'The active key must decrypt newly written drafts.');
$unknownKeyRejected = false;
try { $rotatingCipher->decrypt($newEnvelope['ciphertext'], $newEnvelope['nonce'], $newEnvelope['tag'], 'draft-owner-context', 'retired'); }
catch (RuntimeException) { $unknownKeyRejected = true; }
$assert($unknownKeyRejected, 'A missing key id must fail closed.');

$tamperedDraftRejected = false;
try { $draftCipher->decrypt($sealedDraft['ciphertext'], $sealedDraft['nonce'], $sealedDraft['tag'], 'another-owner-context'); }
catch (UnexpectedValueException) { $tamperedDraftRejected = true; }
$assert($tamperedDraftRejected, 'Draft encryption must authenticate tenant/owner associated data.');
$weakDraftKeyRejected = false;
try { new \App\Dashboard\DashboardFormDraftCipher('short'); }
catch (RuntimeException) { $weakDraftKeyRejected = true; }
$assert($weakDraftKeyRejected, 'Draft encryption must reject weak application keys.');

$ciphertextTamperRejected = false;
$tamperedCiphertext = $sealedDraft['ciphertext'];
$tamperedCiphertext[0] = chr(ord($tamperedCiphertext[0]) ^ 1);
try { $draftCipher->decrypt($tamperedCiphertext, $sealedDraft['nonce'], $sealedDraft['tag'], 'tenant:product:branch:user:form:draft:1'); }
catch (UnexpectedValueException) { $ciphertextTamperRejected = true; }
$assert($ciphertextTamperRejected, 'Draft ciphertext tampering must be detected.');
$invalidTtlRejected = false;
try { new \App\Dashboard\DashboardFormDraftService($draftCipher, 299); }
catch (RuntimeException) { $invalidTtlRejected = true; }
$assert($invalidTtlRejected, 'Draft persistence must reject retention periods below the configured minimum.');

echo "DashboardFormEngineTest: OK\n";
