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
        'team_id', 'mollie_enabled', 'mollie_mode', 'mollie_test_key', 'mollie_live_key', 'without_payment',
        'mail_channel_id', 'issuer', 'frontend_url', 'guest_api_enabled', 'order_number_prefix',
        'invoice_threshold_cents', 'receipt_footer',
    ];

    protected $casts = [
        'mollie_enabled'          => 'boolean',
        'without_payment'         => 'boolean',
        'guest_api_enabled'       => 'boolean',
        'mollie_test_key'         => 'encrypted',
        'mollie_live_key'         => 'encrypted',
        'mail_channel_id'         => 'integer',
        'issuer'                  => 'array',
        'invoice_threshold_cents' => 'integer',
    ];

    protected $hidden = ['mollie_test_key', 'mollie_live_key'];

    protected $attributes = [
        'mollie_enabled'          => false,
        'without_payment'         => false,
        'guest_api_enabled'       => false,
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

    /**
     * Welches Team die Bestellseite (Gast-API) bedient.
     *
     * Eine Instanz bedient genau ein Team. Steht WEBSHOP_GUEST_TEAM_ID in der
     * Umgebung, gilt das – sonst das Team, das in seinen Einstellungen
     * „Bestellseite verbinden“ eingeschaltet hat. Sind es (gegen die Regel
     * beim Speichern) mehrere, ist es keins: lieber aus als das falsche.
     */
    public static function guestTeamId(): ?int
    {
        $env = (int) config('webshop.guest_api.team_id');

        if ($env > 0) {
            return $env;
        }

        $ids = static::withoutGlobalScope('team')->where('guest_api_enabled', true)->limit(2)->pluck('team_id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    public static function guestTeamFromEnv(): bool
    {
        return (int) config('webshop.guest_api.team_id') > 0;
    }

    /** Ohne Mollie bestellen erlaubt? Nur wenn kein Schlüssel greift – das prüft der Checkout. */
    public function allowsWithoutPayment(): bool
    {
        return (bool) $this->without_payment || (bool) config('webshop.payment.without_payment');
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
