<?php

namespace App\Support;

class Access
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'dashboard' => 'اللوحة',
            'properties' => 'العقارات',
            'units' => 'الوحدات',
            'tenants' => 'المستأجرون',
            'leases' => 'العقود',
            'reminders' => 'التذكيرات',
            'collections' => 'التحصيل',
            'receipts' => 'السندات',
            'statements' => 'كشف الحساب',
            'expenses' => 'المصروفات',
            'services' => 'عقود الخدمات',
            'profit' => 'تقرير الربح',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function paths(): array
    {
        return [
            'dashboard' => '/',
            'properties' => '/properties',
            'units' => '/units',
            'tenants' => '/tenants',
            'leases' => '/leases',
            'reminders' => '/reminders',
            'collections' => '/collections',
            'receipts' => '/receipts',
            'statements' => '/statements',
            'expenses' => '/expenses',
            'services' => '/service-contracts',
            'profit' => '/profit-report',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function actions(): array
    {
        return [
            'edit' => 'التعديل',
            'delete' => 'الحذف',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return self::all() + self::actions();
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::labels());
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::all() as $key => $label) {
            $options[] = ['key' => $key, 'label' => $label];
        }

        return $options;
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function actionOptions(): array
    {
        $options = [];

        foreach (self::actions() as $key => $label) {
            $options[] = ['key' => $key, 'label' => $label];
        }

        return $options;
    }
}
