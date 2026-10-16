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
            'collections' => 'التحصيل',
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
            'collections' => '/collections',
            'statements' => '/statements',
            'expenses' => '/expenses',
            'services' => '/service-contracts',
            'profit' => '/profit-report',
        ];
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
}
