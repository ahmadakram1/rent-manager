<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['property_id', 'unit_id', 'category', 'category_detail', 'title', 'payee', 'amount', 'spent_on', 'notes', 'file_path', 'file_name'])]
class Expense extends Model
{
    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'amount' => 'decimal:2',
            'spent_on' => 'date',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function categoryLabel(): string
    {
        if ($this->category === ExpenseCategory::Other && filled($this->category_detail)) {
            return (string) $this->category_detail;
        }

        return $this->category->label();
    }
}
