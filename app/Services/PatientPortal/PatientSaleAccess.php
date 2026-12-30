<?php

namespace App\Services\PatientPortal;

/**
 * Effective access of an actor to one sale (ticket PatientPortaal 22): how the actor relates to the sale holder and
 * which scopes that gives. Only {@see PatientSaleContextService::accessFor()} creates it from a request; modules and
 * actions follow from the scopes, never from a switched-on feature alone.
 */
final readonly class PatientSaleAccess
{
    /** The actor is a person on the sale (saleslead_persons). */
    public const RELATION_SELF = 'self';

    /** The actor holds an active mandate of a person on the sale (ticket PatientPortaal 23). */
    public const RELATION_DELEGATE = 'delegate';

    /** Everything in the dossier except documents and messages: timeline, appointments and the feature blocks. */
    public const SCOPE_DOSSIER = 'dossier';

    /** Read published documents of the sale and upload documents to it. */
    public const SCOPE_DOCUMENTS = 'documents';

    /** Read and start conversations about the sale. */
    public const SCOPE_MESSAGES = 'messages';

    /**
     * Read the payment status and outstanding amount, and (with documents) the documents of type "Financieel" (ticket
     * PatientPortaal 23). Only together with dossier; read only, never paying or changing anything.
     */
    public const SCOPE_FINANCIAL = 'financial';

    /** All relations, in the order Scribe lists them. */
    public const RELATIONS = [self::RELATION_SELF, self::RELATION_DELEGATE];

    /** All scopes, in a fixed order. */
    public const SCOPES = [self::SCOPE_DOSSIER, self::SCOPE_DOCUMENTS, self::SCOPE_MESSAGES, self::SCOPE_FINANCIAL];

    /** Dutch labels of the scopes, for CRM screens. */
    public const SCOPE_LABELS = [
        self::SCOPE_DOSSIER   => 'Dossier',
        self::SCOPE_DOCUMENTS => 'Documenten',
        self::SCOPE_MESSAGES  => 'Berichten',
        self::SCOPE_FINANCIAL => 'Financieel',
    ];

    /** @var list<string> */
    public array $scopes;

    /**
     * @param  list<string>  $scopes  Unknown values are dropped; the order of {@see self::SCOPES} is kept.
     * @param  bool  $canAct  False: read only, no actions.
     */
    public function __construct(
        public string $relation,
        array $scopes,
        public bool $canAct = true,
    ) {
        $this->scopes = array_values(array_intersect(self::SCOPES, $scopes));
    }

    public static function self(): self
    {
        return new self(self::RELATION_SELF, self::SCOPES);
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * Payment status, outstanding amount and the payments module.
     */
    public function allowsFinancial(): bool
    {
        return $this->allows(self::SCOPE_FINANCIAL);
    }

    /**
     * Documents of type "Financieel" (DocumentType::KEY_FINANCIAL) need both the documents and the financial scope: in
     * the list, the counts, the timeline, message attachments and a direct download.
     */
    public function allowsFinancialDocuments(): bool
    {
        return $this->allows(self::SCOPE_DOCUMENTS) && $this->allows(self::SCOPE_FINANCIAL);
    }

    /**
     * @return array{relation: string, scopes: list<string>}
     */
    public function toArray(): array
    {
        return [
            'relation' => $this->relation,
            'scopes'   => $this->scopes,
        ];
    }
}
