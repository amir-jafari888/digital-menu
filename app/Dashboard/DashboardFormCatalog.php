<?php
declare(strict_types=1);

namespace App\Dashboard;

/** Server-owned form catalog. Client manifests never supply handlers or schemas. */
final class DashboardFormCatalog
{
    /** @return array{definitions:DashboardFormRegistry,actions:DashboardFormActionRegistry} */
    public static function build(): array
    {
        $definitions = new DashboardFormRegistry();
        $actions = new DashboardFormActionRegistry();

        $student = DashboardFormDefinition::fromArray([
            'id' => 'student-create',
            'product' => 'education-management',
            'title' => 'ثبت هنرجوی جدید',
            'permission' => 'education.students.manage',
            'entitlement' => 'education.operations.enabled',
            'fields' => [
                ['name' => 'full_name', 'type' => 'text', 'label' => 'نام کامل', 'required' => true, 'max_length' => 160],
                ['name' => 'student_code', 'type' => 'text', 'label' => 'کد هنرجو', 'required' => false, 'max_length' => 60],
                ['name' => 'phone', 'type' => 'tel', 'label' => 'شماره تماس', 'required' => false, 'max_length' => 20],
                ['name' => 'email', 'type' => 'email', 'label' => 'ایمیل', 'required' => false, 'max_length' => 190],
            ],
            'supports_drafts' => false,
        ]);

        $definitions->register($student);
        $actions->register('education-management', 'student-create', new EducationStudentCreateFormHandler());

        return ['definitions' => $definitions, 'actions' => $actions];
    }
}
