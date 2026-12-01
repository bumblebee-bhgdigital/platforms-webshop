<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Models\Stand;
use Platform\Webshop\Support\Eingabe;
use Platform\Webshop\Support\Money;

/**
 * Einrichtung einer Aktion: Stammdaten und Status, Lieferzeiten, Sortiment,
 * Zugangscodes, Stände.
 *
 * Gelesen wird über die Models (Team-Scope), geschrieben über die
 * Werkzeuge (NutztWerkzeuge) – dieselben Regeln wie per MCP.
 */
class ShopSetup extends Component
{
    use NutztWerkzeuge;

    #[Locked]
    public int $shopId;

    /** Stammdaten */
    public array $form = [];

    /**
     * Neue Lieferzeiten: Uhrzeiten werden einzeln gesammelt (als Chips),
     * dann für die gewählten Tage auf einmal angelegt. Tage leer = alle.
     */
    public string $newTime = '';

    /** @var list<string> "HH:MM", sortiert */
    public array $newTimeList = [];

    public array $newDates = [];

    public ?string $newCapacity = null;

    /** Sortiment: product_id => [in, price, max_quantity, is_active] */
    public array $assortment = [];

    /** Reihenfolge der Artikel im Shop (product_id) */
    public array $reihenfolge = [];

    /** Suche in „Artikel hinzufügen“ */
    public string $assortmentSearch = '';

    /** Neue Codes: 'shared' (Sammelcode) | 'single' (Einzelcodes) */
    public string $codeMode = 'shared';

    /** Zugangscodes */
    public string $newCode = '';

    public string $newCodeLabel = '';

    public ?string $newCodeCount = null;

    /** Stände: "A12; Brautmoden Schmidt" je Zeile (Einfügen aus Excel) */
    public string $standsText = '';

    public bool $standsReplace = false;

    /** Ein Stand von Hand */
    public string $newStandNumber = '';

    public string $newStandCompany = '';

    public string $newStandArea = '';

    /** Stand, der gerade in der Zeile bearbeitet wird */
    #[Locked]
    public ?int $editingStand = null;

    public string $editStandCompany = '';

    public string $editStandArea = '';

    public string $standSearch = '';

    public function mount(int $shop): void
    {
        $this->shopId = Shop::findOrFail($shop)->id;
        $this->formLaden();
        $this->sortimentLaden();
    }

    #[Computed]
    public function shop(): Shop
    {
        return Shop::findOrFail($this->shopId);
    }

    protected function formLaden(): void
    {
        $s = $this->shop;

        $this->form = [
            'name'                 => $s->name,
            'slug'                 => $s->slug,
            'description'          => (string) $s->description,
            'notice'               => (string) $s->notice,
            'first_day'            => $s->first_day->toDateString(),
            'last_day'             => $s->last_day->toDateString(),
            'deadline_mode'        => $s->deadline_mode,
            'order_deadline_at'    => $s->order_deadline_at?->format('Y-m-d\TH:i') ?? '',
            'deadline_days_before' => $s->deadline_days_before !== null ? (string) $s->deadline_days_before : '',
            'deadline_time'        => $s->deadline_time ? substr($s->deadline_time, 0, 5) : '23:59',
            'cancellation_mode'    => $s->cancellation_mode,
            'requires_stand'       => (bool) $s->requires_stand,
            'stand_mode'           => $s->stand_mode,
        ];
    }

    protected function sortimentLaden(): void
    {
        $imShop = $this->shop->products()->get()->keyBy('id');

        $this->assortment = [];

        foreach ($this->products as $p) {
            $pivot = $imShop->get($p->id)?->pivot;

            $this->assortment[$p->id] = [
                'in'           => (bool) $pivot,
                'price'        => Money::input($pivot?->price_cents),
                'max_quantity' => $pivot?->max_quantity !== null ? (string) $pivot->max_quantity : '',
                'is_active'    => $pivot ? (bool) $pivot->is_active : true,
            ];
        }

        $this->reihenfolge = $imShop->sortBy(fn ($p) => (int) $p->pivot->sort_order)->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Alle Produkte des Teams – Sortimentsreihenfolge zuerst, dann nach Kategorie. */
    #[Computed]
    public function products(): Collection
    {
        $reihenfolge = $this->shop->products()->get()->mapWithKeys(fn ($p) => [$p->id => (int) $p->pivot->sort_order]);

        $alle = Product::query()->with(['category', 'variants'])->get();
        // Bilder nur für Artikel, die eins haben – sonst eine leere Abfrage.
        $alle->filter(fn ($p) => $p->image_context_file_id)->load('imageFile.variants');

        return $alle
            ->sortBy(fn ($p) => [
                $reihenfolge->has($p->id) ? 0 : 1,
                $reihenfolge[$p->id] ?? 0,
                $p->category?->sort_order ?? PHP_INT_MAX,
                $p->sort_order,
                $p->name,
            ])
            ->values();
    }

    #[Computed]
    public function slots(): Collection
    {
        return DeliverySlot::query()->where('shop_id', $this->shopId)->orderBy('date')->orderBy('time_from')->get();
    }

    #[Computed]
    public function codes(): Collection
    {
        return AccessCode::query()->where('shop_id', $this->shopId)->orderBy('id')->get();
    }

    #[Computed]
    public function stands(): Collection
    {
        return Stand::query()->where('shop_id', $this->shopId)->orderBy('number_sort')->get();
    }

    /** Aktionstage für die Auswahl beim Anlegen von Lieferzeiten. */
    #[Computed]
    public function days(): array
    {
        $tage = [];

        for ($d = $this->shop->first_day->copy(); $d->lte($this->shop->last_day) && count($tage) < 31; $d->addDay()) {
            $tage[] = $d->toDateString();
        }

        return $tage;
    }

    /** Was zum Veröffentlichen noch fehlt – damit niemand erst beim Klick davon erfährt. */
    #[Computed]
    public function openBlockers(): array
    {
        $fehlt = [];

        if (! $this->slots->where('is_active', true)->count()) {
            $fehlt[] = 'mindestens eine aktive Lieferzeit';
        }
        if (! $this->shop->products()->wherePivot('is_active', true)->where('webshop_products.is_active', true)->exists()) {
            $fehlt[] = 'mindestens ein aktives Produkt im Sortiment';
        }
        if (! $this->codes->contains(fn ($c) => $c->isUsable())) {
            $fehlt[] = 'ein gültiger Zugangscode (sonst kommt niemand hinein)';
        }

        return $fehlt;
    }

    // ---------------------------------------------------------------- Stammdaten

    public function saveBasics(): void
    {
        $f = $this->form;

        $args = [
            'shop'              => $this->shopId,
            'name'              => trim($f['name']),
            'slug'              => trim($f['slug']) ?: null,
            'description'       => trim($f['description']) ?: null,
            'notice'            => trim($f['notice']) ?: null,
            'first_day'         => $f['first_day'],
            'last_day'          => $f['last_day'] ?: $f['first_day'],
            'cancellation_mode' => $f['cancellation_mode'],
            'requires_stand'    => (bool) $f['requires_stand'],
            'stand_mode'        => $f['stand_mode'],
        ];

        if ($args['slug'] === null) {
            unset($args['slug']);
        }

        if ($f['deadline_mode'] === Shop::DEADLINE_RELATIVE) {
            if ($f['deadline_days_before'] === '' || ! ctype_digit((string) $f['deadline_days_before'])) {
                $this->addError('basics', 'Bitte angeben, wie viele Tage vor dem ersten Aktionstag Bestellschluss ist.');

                return;
            }
            $args['deadline_days_before'] = (int) $f['deadline_days_before'];
            $args['deadline_time']        = $f['deadline_time'] ?: '23:59';
        } else {
            if (! $f['order_deadline_at']) {
                $this->addError('basics', 'Bitte einen Bestellschluss angeben.');

                return;
            }
            $args['order_deadline_at'] = str_replace('T', ' ', $f['order_deadline_at']);
        }

        if ($this->werkzeug('webshop.shops.PUT', $args, 'basics') !== null) {
            unset($this->shop, $this->days);
            $this->formLaden();
            $this->gemeldet('Gespeichert.');
        }
    }

    public function setStatus(string $status): void
    {
        if (! in_array($status, ShopStatus::values(), true)) {
            return;
        }

        if ($this->werkzeug('webshop.shops.PUT', ['shop' => $this->shopId, 'status' => $status], 'status') !== null) {
            unset($this->shop);
            $this->gemeldet('Status: ' . ShopStatus::from($status)->label() . '.');
        }
    }

    public function deleteShop()
    {
        if ($this->werkzeug('webshop.shops.DELETE', ['shop' => $this->shopId], 'status') !== null) {
            return $this->redirectRoute('webshop.shops.index', navigate: true);
        }
    }

    // ---------------------------------------------------------------- Lieferzeiten

    /** Uhrzeit aus dem Feld in die Liste – „12“, „12.30“, „1230“ gehen auch. */
    public function addTime(): void
    {
        $this->resetErrorBag('slots');

        if (trim($this->newTime) === '') {
            return;
        }

        try {
            $zeiten = Eingabe::uhrzeiten($this->newTime);
        } catch (\InvalidArgumentException $e) {
            $this->addError('slots', $e->getMessage());

            return;
        }

        $liste = array_values(array_unique([...$this->newTimeList, ...$zeiten]));
        sort($liste);
        $this->newTimeList = $liste;
        $this->newTime = '';
    }

    public function removeTime(string $zeit): void
    {
        $this->newTimeList = array_values(array_diff($this->newTimeList, [$zeit]));
    }

    public function toggleDay(string $tag): void
    {
        if (! in_array($tag, $this->days, true)) {
            return;
        }

        $this->newDates = in_array($tag, $this->newDates, true)
            ? array_values(array_diff($this->newDates, [$tag]))
            : [...$this->newDates, $tag];
    }

    public function addSlots(): void
    {
        // Was noch im Feld steht, zählt mit – sonst wundert man sich.
        if (trim($this->newTime) !== '') {
            $this->addTime();
            if ($this->getErrorBag()->has('slots')) {
                return;
            }
        }

        if (! $this->newTimeList) {
            $this->addError('slots', 'Bitte mindestens eine Uhrzeit hinzufügen.');

            return;
        }

        $args = ['shop' => $this->shopId, 'times' => $this->newTimeList];

        if ($this->newDates) {
            $args['dates'] = array_values(array_intersect($this->newDates, $this->days));
        }
        if ($this->newCapacity !== null && $this->newCapacity !== '') {
            $args['capacity'] = (int) $this->newCapacity;
        }

        $r = $this->werkzeug('webshop.slots.bulk.POST', $args, 'slots');

        if ($r !== null) {
            $this->newTimeList = [];
            $this->newDates = [];
            $this->newCapacity = null;
            unset($this->slots, $this->openBlockers);
            $this->gemeldet($r['created_count'] . ' Lieferzeit(en) angelegt' . ($r['skipped'] ? ', ' . count($r['skipped']) . ' gab es schon' : '') . '.');
        }
    }

    public function toggleSlot(int $id): void
    {
        $slot = DeliverySlot::query()->where('shop_id', $this->shopId)->findOrFail($id);

        if ($this->werkzeug('webshop.slots.PUT', ['slot_id' => $slot->id, 'is_active' => ! $slot->is_active], 'slots') !== null) {
            unset($this->slots, $this->openBlockers);
        }
    }

    public function deleteSlot(int $id): void
    {
        $slot = DeliverySlot::query()->where('shop_id', $this->shopId)->findOrFail($id);

        if ($this->werkzeug('webshop.slots.DELETE', ['slot_id' => $slot->id], 'slots') !== null) {
            unset($this->slots, $this->openBlockers);
        }
    }

    // ---------------------------------------------------------------- Sortiment

    /**
     * Jede Änderung wird sofort gespeichert – als ganze Liste (replace) mit
     * fester Reihenfolge. Das Werkzeug überschreibt bei „merge“ alle Felder
     * eines Eintrags; die ganze Liste zu schicken ist die eine Fassung, bei
     * der nichts halb übernommen wird.
     */
    protected function sortimentSpeichern(?string $meldung = null): bool
    {
        $items = [];
        $namen = $this->products->keyBy('id');

        foreach ($this->reihenfolge as $i => $pid) {
            $a = $this->assortment[$pid] ?? null;
            if (! $a || empty($a['in'])) {
                continue;
            }

            $preis = trim((string) ($a['price'] ?? ''));
            $max   = trim((string) ($a['max_quantity'] ?? ''));

            if ($max !== '' && (! ctype_digit($max) || (int) $max < 1)) {
                $this->addError('assortment', 'Höchstmenge bei „' . ($namen[$pid]->name ?? $pid) . '“ muss eine ganze Zahl ab 1 sein.');

                return false;
            }

            $items[] = [
                'product_id'   => (int) $pid,
                'price'        => $preis === '' ? null : $preis,
                'max_quantity' => $max === '' ? null : (int) $max,
                'sort_order'   => $i,
                'is_active'    => (bool) ($a['is_active'] ?? true),
            ];
        }

        $this->resetErrorBag('assortment');
        $r = $this->werkzeug('webshop.shops.products.PUT', ['shop' => $this->shopId, 'mode' => 'replace', 'items' => $items], 'assortment');

        if ($r === null) {
            return false;
        }

        unset($this->openBlockers);
        if ($meldung) {
            $this->dispatch('webshop-saved', text: $meldung);
        }

        return true;
    }

    /** Für das alte „Sortiment speichern“ und MCP-ähnliche Aufrufe. */
    public function saveAssortment(): void
    {
        if ($this->sortimentSpeichern()) {
            $this->gemeldet('Sortiment gespeichert.');
        }
    }

    public function addToShop(int $pid): void
    {
        $this->hinein([$pid]);
    }

    /** Alle Artikel einer Kategorie (0 = ohne Kategorie), die noch fehlen. */
    public function addCategory(int $categoryId): void
    {
        $ids = $this->products
            ->filter(fn ($p) => (int) $p->category_id === $categoryId && empty($this->assortment[$p->id]['in']))
            ->pluck('id')->all();

        $this->hinein($ids);
    }

    protected function hinein(array $ids): void
    {
        foreach ($ids as $pid) {
            if (! isset($this->assortment[$pid])) {
                continue;
            }
            $this->assortment[$pid]['in'] = true;
            if (! in_array($pid, $this->reihenfolge, true)) {
                $this->reihenfolge[] = (int) $pid;
            }
        }

        $this->sortimentSpeichern();
    }

    public function removeFromShop(int $pid): void
    {
        if (isset($this->assortment[$pid])) {
            $this->assortment[$pid]['in'] = false;
            $this->assortment[$pid]['price'] = '';
            $this->assortment[$pid]['max_quantity'] = '';
            $this->assortment[$pid]['is_active'] = true;
        }
        $this->reihenfolge = array_values(array_diff($this->reihenfolge, [$pid]));

        $this->sortimentSpeichern();
    }

    public function toggleInShop(int $pid): void
    {
        if (! empty($this->assortment[$pid]['in'])) {
            $this->assortment[$pid]['is_active'] = ! ($this->assortment[$pid]['is_active'] ?? true);
            $this->sortimentSpeichern();
        }
    }

    /** Hoch/runter – innerhalb der Kategorie, denn so zeigt der Shop sie. */
    public function move(int $pid, int $richtung): void
    {
        $kat   = $this->products->keyBy('id')->map(fn ($p) => (int) $p->category_id);
        $liste = array_values(array_filter($this->reihenfolge, fn ($id) => ($kat[$id] ?? 0) === ($kat[$pid] ?? 0)));
        $pos   = array_search($pid, $liste, true);
        $ziel  = $pos === false ? false : $pos + ($richtung < 0 ? -1 : 1);

        if ($ziel === false || ! isset($liste[$ziel])) {
            return;
        }

        $a = array_search($liste[$pos], $this->reihenfolge, true);
        $b = array_search($liste[$ziel], $this->reihenfolge, true);
        [$this->reihenfolge[$a], $this->reihenfolge[$b]] = [$this->reihenfolge[$b], $this->reihenfolge[$a]];

        $this->sortimentSpeichern();
    }

    /** Preis oder Höchstmenge geändert (beim Verlassen des Feldes). */
    public function updatedAssortment($value, $key): void
    {
        [$pid, $feld] = array_pad(explode('.', (string) $key, 2), 2, null);

        if (in_array($feld, ['price', 'max_quantity'], true) && ! empty($this->assortment[$pid]['in'])) {
            $this->sortimentSpeichern('Gespeichert');
        }
    }

    // ---------------------------------------------------------------- Zugangscodes

    public function addCode(): void
    {
        $args = ['shop' => $this->shopId, 'label' => trim($this->newCodeLabel) ?: null];

        if ($this->codeMode === 'single') {
            if ($this->newCodeCount === null || $this->newCodeCount === '' || (int) $this->newCodeCount < 1) {
                $this->addError('codes', 'Bitte angeben, wie viele Einzelcodes erzeugt werden sollen.');

                return;
            }
            $args['count'] = (int) $this->newCodeCount;
        } elseif (trim($this->newCode) !== '') {
            $args['code'] = mb_strtoupper(trim($this->newCode));
        } else {
            $this->addError('codes', 'Bitte einen Code eintragen, z. B. HERA2027.');

            return;
        }

        $r = $this->werkzeug('webshop.access-codes.POST', $args, 'codes');

        if ($r !== null) {
            $this->newCode = $this->newCodeLabel = '';
            $this->newCodeCount = null;
            unset($this->codes, $this->openBlockers);
            $this->gemeldet($r['created_count'] === 1 ? 'Code angelegt.' : "{$r['created_count']} Codes angelegt.");
        }
    }

    public function toggleCode(int $id): void
    {
        $code = AccessCode::query()->where('shop_id', $this->shopId)->findOrFail($id);

        if ($this->werkzeug('webshop.access-codes.PUT', ['access_code_id' => $code->id, 'revoked' => ! $code->revoked_at], 'codes') !== null) {
            unset($this->codes, $this->openBlockers);
        }
    }

    public function deleteCode(int $id): void
    {
        $code = AccessCode::query()->where('shop_id', $this->shopId)->findOrFail($id);

        if ($this->werkzeug('webshop.access-codes.DELETE', ['access_code_id' => $code->id], 'codes') !== null) {
            unset($this->codes, $this->openBlockers);
        }
    }

    // ---------------------------------------------------------------- Stände

    public function importStands(): void
    {
        $zeilen = Eingabe::staende($this->standsText);

        if (! $zeilen) {
            $this->addError('stands', 'Bitte Stände eintragen: eine Zeile je Stand, „Nummer; Firma“.');

            return;
        }

        $r = $this->werkzeug('webshop.stands.bulk.POST', [
            'shop' => $this->shopId, 'mode' => $this->standsReplace ? 'replace' : 'merge', 'stands' => $zeilen,
        ], 'stands');

        if ($r !== null) {
            $this->standsText = '';
            unset($this->stands);

            $text = "{$r['created']} neu, {$r['updated']} aktualisiert" . ($r['deactivated'] ? ", {$r['deactivated']} deaktiviert" : '') . '.';

            if ($r['failed']) {
                $this->addError('stands', count($r['failed']) . ' Zeile(n) übersprungen: ' . collect($r['failed'])->map(fn ($f) => 'Zeile ' . ($f['index'] + 1) . ' – ' . $f['error'])->implode('; '));
            }

            $this->gemeldet('Stände: ' . $text);
        }
    }

    /** Ein Stand von Hand. Gibt es die Nummer schon, werden Firma/Bereich aktualisiert. */
    public function addStand(): void
    {
        $nummer = trim($this->newStandNumber);

        if ($nummer === '') {
            $this->addError('newStandNumber', 'Bitte eine Standnummer angeben.');

            return;
        }

        $gabEs = Stand::query()->where('shop_id', $this->shopId)->where('number', $nummer)->exists();

        $r = $this->werkzeug('webshop.stands.bulk.POST', [
            'shop' => $this->shopId, 'mode' => 'merge',
            'stands' => [['number' => $nummer, 'company' => trim($this->newStandCompany) ?: null, 'area' => trim($this->newStandArea) ?: null]],
        ], 'newStandNumber');

        if ($r !== null) {
            $this->reset('newStandNumber', 'newStandCompany', 'newStandArea');
            unset($this->stands);
            $this->gemeldet($gabEs ? "Stand {$nummer} aktualisiert." : "Stand {$nummer} angelegt.");
            $this->dispatch('webshop-stand-added');
        }
    }

    public function editStand(int $id): void
    {
        $stand = Stand::query()->where('shop_id', $this->shopId)->findOrFail($id);

        $this->resetErrorBag();
        $this->editingStand     = $stand->id;
        $this->editStandCompany = (string) $stand->company;
        $this->editStandArea    = (string) $stand->area;
    }

    public function updateStand(): void
    {
        $stand = Stand::query()->where('shop_id', $this->shopId)->findOrFail((int) $this->editingStand);

        $r = $this->werkzeug('webshop.stands.bulk.POST', [
            'shop' => $this->shopId, 'mode' => 'merge',
            'stands' => [['number' => $stand->number, 'company' => trim($this->editStandCompany) ?: null, 'area' => trim($this->editStandArea) ?: null]],
        ], 'stands');

        if ($r !== null) {
            $this->editingStand = null;
            unset($this->stands);
        }
    }

    public function deleteStand(int $id): void
    {
        $stand = Stand::query()->where('shop_id', $this->shopId)->findOrFail($id);

        if ($this->werkzeug('webshop.stands.DELETE', ['stand_id' => $stand->id], 'stands') !== null) {
            unset($this->stands);
        }
    }

    public function render()
    {
        return view('webshop::livewire.shop-setup')->layout('platform::layouts.app');
    }
}
