<?php

namespace App\Support;

use Illuminate\Validation\Validator;

class CheckBatch
{
    public static function assert(Validator $validator, mixed $checks, string $annual, int $count): void
    {
        if (! is_array($checks)) {
            return;
        }

        if (count($checks) !== $count) {
            $validator->errors()->add('checks', 'عدد الشيكات يجب أن يساوي عدد الدفعات.');
        }

        $sum = '0.00';
        $seen = [];

        foreach ($checks as $index => $check) {
            if (! is_array($check)) {
                continue;
            }

            $sum = bcadd($sum, bcadd((string) ($check['amount'] ?? '0'), '0', 2), 2);
            $number = trim((string) ($check['number'] ?? ''));
            if ($number !== '' && isset($seen[$number])) {
                $validator->errors()->add('checks.'.$index.'.number', 'رقم الشيك مكرر في هذا العقد.');
            }
            if ($number !== '') {
                $seen[$number] = true;
            }
        }

        if (bccomp($sum, bcadd($annual, '0', 2), 2) !== 0) {
            $validator->errors()->add('checks', 'مجموع الشيكات يجب أن يساوي الإيجار السنوي.');
        }
    }
}
