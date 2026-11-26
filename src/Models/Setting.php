<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Platform\Webshop\Models\Concerns\BelongsToTeam;

/**
 * Einstellungen des Webshops je Team: Zahlung, Absender, Belegangaben.
 *
 * Eigene Tabelle statt der von PausePlus – der Webshop steht für sich.
 */
class Setting extends Model
{
    use BelongsToTeam;

    public const ISSUER_FIELDS = ['name', 'street', 'zip', 'city', 'email', 'phone', 'tax_number', 'vat_id'];

    protected $table = 'webshop_settings';

    protected $fillable = [
        'team_id', 'mollie_enabled', 'mollie_mode', 'mollie_test_key', 'mollie_live_key',
        'mail_channel_id', 'issuer', 'frontend_url', 'order_number_prefix',
        'invoice_threshold_cents', 'receipt_footer',
    ];

    protected $casts = [
        'mollie_enabled'          => 'boolean',
        'mollie_test_key'         => 'encrypted',
        'mollie_live_key'         => 'encrypted',
        'mail_channel_id'         => 'integer',
        'issuer'                  => 'array',
        'invoice_threshold_cents' => 'integer',
    ];

    protected $hidden = ['mollie_test_key', 'mollie_live_key'];

    protected $attributes = [
        'mollie_enabled'          => false,
        'mollie_mode'             => 'test',
        'order_number_prefix'     => 'WS',
        'invoice_threshold_cents' => 25000,
    ];

    /** Einstellungen des Teams – ungespeichert mit Vorgaben, wenn es noch keine gibt. */
    public static function forTeam(int $teamId): self
    {
        return static::withoutGlobalScope('team')->where('team_id', $teamId)->first()
            ?? new static(['team_id' => $teamId]);
    }

    public function mollieKey(): ?string
    {
        $key = $this->mollie_mode === 'live' ? $this->mollie_live_key : $this->mollie_test_key;

        return filled($key) ? $key : null;
    }

    /** @return array<string, ?string> alle Felder vorhanden, leere als null */
    public function issuer(): array
    {
        $data = is_array($this->issuer) ? $this->issuer : [];

        return collect(self::ISSUER_FIELDS)
            ->mapWithKeys(fn ($f) => [$f => filled($data[$f] ?? null) ? trim((string) $data[$f]) : null])
            ->all();
    }

    /**
     * Fehlt etwas, ohne das ein Kaufbeleg nicht als Kleinbetragsrechnung
     * taugt? (§ 33 UStDV: Name und Anschrift des leistenden Unternehmers.)
     *
     * @return list<string>
     */
    public function missingIssuerFields(): array
    {
        $i = $this->issuer();

        return array_values(array_filter(['name', 'street', 'zip', 'city'], fn ($f) => $i[$f] === null));
    }
}
