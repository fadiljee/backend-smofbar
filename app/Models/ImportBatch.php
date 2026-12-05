<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    protected $fillable = [
        'user_id',
        'filename',
        'file_path',
        'file_hash',
        'status',
        'total_rows',
        'new_count',
        'updated_count',
        'error_count',
        'missing_count',
        'errors',
        'missing',
        'credentials_path',
        'credentials_downloaded_at',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'errors' => 'array',
            'missing' => 'array',
            'credentials_downloaded_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
