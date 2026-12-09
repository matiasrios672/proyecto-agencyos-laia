<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientLink extends Model
{
    use Audited;

    public const CATEGORIES = [
        'carpeta' => 'Carpeta o archivo de Drive',
        'logo' => 'Logo',
        'tipografia' => 'Tipografía',
        'otro' => 'Otro',
    ];

    /** Sitios desde los que se aceptan links (Drive y servicios de diseño habituales). */
    public const ALLOWED_HOSTS = ['drive.google.com', 'docs.google.com', 'fonts.google.com', 'canva.com', 'figma.com', 'dropbox.com'];

    protected $fillable = ['client_id', 'category', 'label', 'url', 'note'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public static function hostAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        $host = strtolower($parts['host']);

        foreach (self::ALLOWED_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
