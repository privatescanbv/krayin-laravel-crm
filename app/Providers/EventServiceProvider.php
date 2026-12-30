<?php

namespace App\Providers;

use App\Events\OrderMarkedAsSent;
use App\Events\PatientFormCompletedEvent;
use App\Events\PatientFormStatusUpdatedEvent;
use App\Events\PatientNotifyEvent;
use App\Listeners\AttachInfoCardsToOrder;
use App\Listeners\CreateFormReviewTask;
use App\Listeners\CreatePatientNotification;
use App\Listeners\LogGvlFormCompleted;
use App\Listeners\NotifyPatientFormCompleted;
use App\Listeners\SchedulePatientPortalNotifyEmail;
use App\Listeners\StoreOrderConfirmationPdf;
use App\Listeners\UpdateAnamnesisFormStatus;
use App\Observers\SalesLeadListener;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        'lead.workflows.after' => [
            SalesLeadListener::class,
        ],
        OrderMarkedAsSent::class => [
            StoreOrderConfirmationPdf::class,
            AttachInfoCardsToOrder::class,
        ],
        PatientNotifyEvent::class => [
            CreatePatientNotification::class,
            SchedulePatientPortalNotifyEmail::class,
        ],
        PatientFormCompletedEvent::class => [
            CreateFormReviewTask::class,
            NotifyPatientFormCompleted::class,
            LogGvlFormCompleted::class,
        ],
        PatientFormStatusUpdatedEvent::class => [
            UpdateAnamnesisFormStatus::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
