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

    /** Everything in the dossier except documents and messages: timeline, appointments and the feature blocks. */
    public const SCOPE_DOSSIER = 'dossier';

    /** Read published documents of the sale and upload documents to it. */
    public const SCOPE_DOCUMENTS = 'documents';

    /** Read and start conversations about the sale. */
    public const SCOPE_MESSAGES = 'messages';

    /** All relations, in the order Scribe lists them. A delegate (authorised representative) follows with the mandate card. */
    public const RELATIONS = [self::RELATION_SELF];

    /** All scopes, in a fixed order. */
    public const SCOPES = [self::SCOPE_DOSSIER, self::SCOPE_DOCUMENTS, self::SCOPE_MESSAGES];

    /**
     * @param  list<string>  $scopes  Unknown values are dropped; the order of {@see self::SCOPES} is kept.
     */
    public function __construct(
        public string $relation,
        public array $scopes,
    ) {}

    public static function self(): self
    {
        return new self(self::RELATION_SELF, self::SCOPES);
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * @return array{relation: string, scopes: list<string>}
     */
    public function toArray(): array
    {
        return [
            'relation' => $this->relation,
            'scopes'   => array_values(array_intersect(self::SCOPES, $this->scopes)),
        ];
    }
}
