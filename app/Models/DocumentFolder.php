<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Folder buatan pengguna pada menu Documents. */
class DocumentFolder extends Model
{
    protected $guarded = [];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Termasuk dokumen di Trash, agar folder tidak terhapus selama masih ada isinya. */
    public function documents(): HasMany
    {
        return $this->hasMany(AuditDocument::class, 'folder_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Ganti nama & hapus folder: pembuatnya atau Administrator. */
    public function canManage(User $user): bool
    {
        return $user->can('manage-data') || (int) $this->created_by === (int) $user->id;
    }
}
