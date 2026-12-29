<?php

namespace App\Enums;

/**
 * Patient-facing payment status of a sale (ticket PatientPortaal 17), over all orders of the sale.
 * Per order the CRM rule applies (Order::payableTotal(), Order::netReceivedAmount()); this only combines them.
 */
enum PatientPaymentStatus: string
{
    case Open = 'open';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Refunded = 'refunded';

    /**
     * Nothing to pay: paid when money was received (a refund not yet paid out), refunded after a paid-out refund,
     * otherwise null. Something to pay: paid when nothing is outstanding, else open or partially paid.
     */
    public static function forSale(bool $hasPayable, int $outstandingCents, bool $hasReceived, bool $hasPaidOutRefund): ?self
    {
        if (! $hasPayable) {
            return match (true) {
                $hasReceived      => self::Paid,
                $hasPaidOutRefund => self::Refunded,
                default           => null,
            };
        }

        if ($outstandingCents <= 0) {
            return self::Paid;
        }

        return $hasReceived ? self::PartiallyPaid : self::Open;
    }

    public function label(): string
    {
        return match ($this) {
            self::Open          => 'Openstaand',
            self::PartiallyPaid => 'Gedeeltelijk betaald',
            self::Paid          => 'Betaald',
            self::Refunded      => 'Terugbetaald',
        };
    }
}
