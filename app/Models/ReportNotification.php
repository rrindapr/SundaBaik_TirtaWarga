<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportNotification extends Model
{
    protected $table = 'report_notifications';

    protected $fillable = [
        'user_id',
        'laporan_id',
        'status_log_id',
        'status',
        'title',
        'message',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'status'  => 'integer',
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(LaporanPaceklik::class, 'laporan_id');
    }

    public function statusLog(): BelongsTo
    {
        return $this->belongsTo(LogStatusLaporan::class, 'status_log_id');
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }
}