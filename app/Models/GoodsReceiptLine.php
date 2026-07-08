<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptLine extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'goods_receipt_id', 'commitment_line_id', 'description',
        'ordered_qty', 'received_qty', 'accepted_qty', 'rejected_qty', 'unit_price', 'conformity',
    ];

    protected function casts(): array
    {
        return [
            'ordered_qty' => 'decimal:4',
            'received_qty' => 'decimal:4',
            'accepted_qty' => 'decimal:4',
            'rejected_qty' => 'decimal:4',
            'unit_price' => 'decimal:4',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function commitmentLine(): BelongsTo
    {
        return $this->belongsTo(CommitmentLine::class);
    }
}
