<?php

namespace App\Models;

use App\Enums\EmailCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * Admin-editable email text. Subject and body are Markdown with {{variables}},
 * rendered by App\Services\Mail\TemplateRenderer — never compiled as Blade.
 * The defaults live in App\Services\Mail\TemplateCatalog.
 *
 * @property EmailCategory $category
 * @property array<string, string> $available_variables name => sample value
 */
#[Fillable(['key', 'category', 'subject', 'body', 'description', 'available_variables', 'is_active'])]
class EmailTemplate extends Model
{
    use HasTranslations, LogsActivity;

    /** @var list<string> */
    public array $translatable = ['subject', 'body'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => EmailCategory::class,
            'available_variables' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('emails')->logOnly(['subject', 'body', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }
}
