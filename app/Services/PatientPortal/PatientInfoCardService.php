<?php

namespace App\Services\PatientPortal;

use App\Models\InfoCardRead;
use App\Models\PatientMandate;
use App\Models\SalesLead;
use App\Services\InfoCards\InfoCardSource;
use App\Services\InfoCards\InfoCardUnreadableException;
use App\Services\InfoCards\PublishedInfoCard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Person;

/**
 * Info cards of one sale (dossier) in the patient portal (ticket #789), on top of {@see InfoCardSource} (#282): which
 * cards, which publication and language, the read status and read registration. No product rules, no cache and no
 * frozen version: every call reads the current links of the orders of the sale and the latest publication.
 *
 * Read status is per patient, sale and language, whoever registered it (patient or delegate): `unread` (never read in
 * this language), `read` (the latest version, or only editorial publications since) or `updated` (a relevant
 * publication since the last registered version). A newer version is never counted as read by itself.
 */
class PatientInfoCardService
{
    public const READ_STATUS_UNREAD = 'unread';

    public const READ_STATUS_READ = 'read';

    public const READ_STATUS_UPDATED = 'updated';

    public const READ_STATUSES = [self::READ_STATUS_UNREAD, self::READ_STATUS_READ, self::READ_STATUS_UPDATED];

    public const MESSAGE_UNAVAILABLE = 'Deze infokaart is op dit moment niet beschikbaar. Probeer het later opnieuw.';

    public const MESSAGE_STALE_VERSION = 'Er is een nieuwere versie van deze infokaart. Open de actuele versie en registreer die als gelezen.';

    public const MESSAGE_WRONG_VERSION = 'Deze versie hoort niet bij deze infokaart in deze taal.';

    /** Outcome of {@see self::registerRead()}. */
    public const READ_CREATED = 'created';

    public const READ_EXISTING = 'existing';

    public const READ_STALE = 'stale';

    public const READ_UNREADABLE = 'unreadable';

    public const READ_NOT_FOUND = 'not_found';

    public function __construct(
        private readonly InfoCardSource $source,
        private readonly PatientMandateService $mandates,
    ) {}

    /**
     * Linked cards of the sale with a publication, in card id order; one entry per card with every linking order.
     *
     * @return list<array{publication: PublishedInfoCard, orders: list<int>}>
     */
    public function cardsForSale(SalesLead $sale, string $language): array
    {
        $cards = [];

        foreach ($this->source->cardIdsForSale($sale->id) as $cardId => $orders) {
            $publication = $this->source->latestPublicationOrFallback($cardId, $language);

            if ($publication !== null) {
                $cards[] = ['publication' => $publication, 'orders' => $orders];
            }
        }

        return $cards;
    }

    /**
     * One card of the sale; null when it is not linked to an order of the sale or has no publication.
     *
     * @return array{publication: PublishedInfoCard, orders: list<int>}|null
     */
    public function cardForSale(SalesLead $sale, string $cardId, string $language): ?array
    {
        $orders = ctype_digit($cardId) ? ($this->source->cardIdsForSale($sale->id)[(int) $cardId] ?? null) : null;
        $publication = $orders === null ? null : $this->source->latestPublicationOrFallback((int) $cardId, $language);

        return $publication === null ? null : ['publication' => $publication, 'orders' => $orders];
    }

    /**
     * PDF of the latest publication (template and content as in the CRM), or null when the card is not available.
     *
     * @return array{publication: PublishedInfoCard, pdf: string}|null
     *
     * @throws InfoCardUnreadableException
     */
    public function pdfForSale(SalesLead $sale, string $cardId, string $language): ?array
    {
        $card = $this->cardForSale($sale, $cardId, $language);

        if ($card === null) {
            return null;
        }

        $publication = $card['publication'];
        $pdf = $this->source->pdf($publication->cardId, $publication->language);

        return $pdf === null ? null : ['publication' => $publication, 'pdf' => $pdf];
    }

    /**
     * Read status of each publication for the patient in this sale, in one query.
     *
     * @param  list<PublishedInfoCard>  $publications
     * @return array<int, array{read_status: string, last_read_version: int|null, last_read_at: string|null}> by card id
     */
    public function readStatuses(Person $patient, SalesLead $sale, array $publications): array
    {
        if ($publications === []) {
            return [];
        }

        $reads = InfoCardRead::query()
            ->join('info_card_versions', 'info_card_versions.id', '=', 'info_card_reads.info_card_version_id')
            ->join('info_card_variants', 'info_card_variants.id', '=', 'info_card_versions.info_card_variant_id')
            ->where('info_card_reads.person_id', $patient->id)
            ->where('info_card_reads.sales_lead_id', $sale->id)
            ->whereIn('info_card_variants.info_card_id', array_map(fn (PublishedInfoCard $publication) => $publication->cardId, $publications))
            ->get(['info_card_variants.info_card_id', 'info_card_variants.language', 'info_card_versions.version', 'info_card_reads.read_at']);

        $statuses = [];

        foreach ($publications as $publication) {
            $own = $reads->filter(fn ($read) => (int) $read->info_card_id === $publication->cardId && $read->language === $publication->language);
            $lastVersion = $own->max(fn ($read) => (int) $read->version);
            $lastReadAt = $lastVersion === null ? null : $own->where('version', $lastVersion)->max(fn ($read) => $read->read_at);

            $statuses[$publication->cardId] = [
                'read_status' => match (true) {
                    $lastVersion === null                                                                             => self::READ_STATUS_UNREAD,
                    $lastVersion >= $publication->version                                                             => self::READ_STATUS_READ,
                    $this->source->hasRelevantChangeSince($publication->cardId, $publication->language, $lastVersion) => self::READ_STATUS_UPDATED,
                    default                                                                                           => self::READ_STATUS_READ,
                },
                'last_read_version' => $lastVersion,
                'last_read_at'      => $lastReadAt?->utc()->toIso8601ZuluString(),
            ];
        }

        return $statuses;
    }

    /**
     * Registers that $actor read version $versionId of a card of the sale. Check and write in one transaction, with the
     * language variant locked so a publication in between cannot make a stale version count as the current one. The
     * same registration twice gives READ_EXISTING, never a second row or an error (unique index). A version of another
     * card or language: 422 on version_id. A delegate's registration is in the logbook of the patient (ids only).
     *
     * @return array{outcome: string, card: array{publication: PublishedInfoCard, orders: list<int>}|null}
     *
     * @throws ValidationException
     */
    public function registerRead(Person $patient, SalesLead $sale, string $cardId, int $versionId, string $language, Person $actor, ?PatientMandate $mandate): array
    {
        return DB::transaction(function () use ($patient, $sale, $cardId, $versionId, $language, $actor, $mandate): array {
            $card = $this->cardForSale($sale, $cardId, $language);

            if ($card === null) {
                return ['outcome' => self::READ_NOT_FOUND, 'card' => null];
            }

            $publication = $card['publication'];

            if (! $this->source->isVersionOf($versionId, $publication->cardId, $publication->language)) {
                throw ValidationException::withMessages(['version_id' => self::MESSAGE_WRONG_VERSION]);
            }

            $current = $this->source->lockLatestPublication($publication->cardId, $publication->language) ?? $publication;
            $card['publication'] = $current;

            if ($current->contentUnreadable) {
                return ['outcome' => self::READ_UNREADABLE, 'card' => $card];
            }

            if ($current->versionId !== $versionId) {
                return ['outcome' => self::READ_STALE, 'card' => $card];
            }

            $created = $this->createRead([
                'person_id'            => $patient->id,
                'sales_lead_id'        => $sale->id,
                'info_card_version_id' => $versionId,
                'actor_person_id'      => $actor->id,
                'relation'             => $mandate === null ? PatientSaleAccess::RELATION_SELF : PatientSaleAccess::RELATION_DELEGATE,
                'patient_mandate_id'   => $mandate?->id,
                'read_at'              => now('UTC'),
            ]);

            if ($created && $mandate !== null) {
                $this->mandates->logDelegateAction(
                    $mandate,
                    "infokaart {$current->cardId} versie {$current->version} als gelezen geregistreerd namens de patiënt",
                    PatientMandateService::OBJECT_INFO_CARD,
                    $current->cardId,
                );
            }

            return ['outcome' => $created ? self::READ_CREATED : self::READ_EXISTING, 'card' => $card];
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRead(array $attributes): bool
    {
        $exists = InfoCardRead::query()
            ->where('person_id', $attributes['person_id'])
            ->where('sales_lead_id', $attributes['sales_lead_id'])
            ->where('info_card_version_id', $attributes['info_card_version_id'])
            ->where('actor_person_id', $attributes['actor_person_id'])
            ->exists();

        if ($exists) {
            return false;
        }

        try {
            // A savepoint, so a unique conflict of a simultaneous request does not abort the surrounding transaction.
            DB::transaction(fn () => InfoCardRead::create($attributes));

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
