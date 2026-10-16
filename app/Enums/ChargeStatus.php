<?php

namespace App\Enums;

enum ChargeStatus: string
{
    case Due = 'due';
    case Partial = 'partial';
    case Paid = 'paid';
}
