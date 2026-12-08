<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportIssue extends Model
{
    protected $table = 'import_issue';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['selesai' => 'boolean'];
    }
}
