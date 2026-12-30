<?php

// @formatter:off
// phpcs:ignoreFile
/**
 * A helper file for your Eloquent Models
 * Copy the phpDocs from this file to the correct Model,
 * And remove them from this file, to prevent double declarations.
 *
 * @author Barry vd. Heuvel <barryvdh@gmail.com>
 */


namespace App\Models{
/**
 * @property int $id
 * @property int $activity_id
 * @property \App\Enums\ActivityActionType $type
 * @property string|null $body
 * @property \App\Enums\CallStatus|string|null $call_status
 * @property int|null $reschedule_days
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\Activity\Models\Activity $activity
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereCallStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereRescheduleDays($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAction whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperActivityAction {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string|null $street
 * @property string $house_number
 * @property string|null $postal_code
 * @property string|null $house_number_suffix
 * @property string|null $state
 * @property string|null $city
 * @property string|null $country
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read mixed $full_address
 * @property-read string $multiline_address
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\AddressFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereHouseNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereHouseNumberSuffix($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address wherePostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereStreet($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Address whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAddress {}
}

namespace App\Models{
/**
 * One email send to a clinic department; PDFs per patient are {@see AfbPersonDocument} rows.
 *
 * @property int $id
 * @property int $clinic_id
 * @property int|null $clinic_department_id
 * @property int|null $email_id
 * @property \App\Enums\AfbDispatchType $type
 * @property \App\Enums\AfbDispatchStatus $status
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $last_attempt_at
 * @property int $attempt
 * @property string|null $error_message
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Clinic $clinic
 * @property-read \App\Models\ClinicDepartment|null $clinicDepartment
 * @property-read \Webkul\Email\Models\Email|null $email
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AfbPersonDocument> $personDocuments
 * @property-read int|null $person_documents_count
 * @method static \Database\Factories\AfbDispatchFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereAttempt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereClinicDepartmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereEmailId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereLastAttemptAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbDispatch whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAfbDispatch {}
}

namespace App\Models{
/**
 * One generated AFB PDF for a patient, linked to a CRM order and parent dispatch (email run).
 *
 * @property int $id
 * @property int $afb_dispatch_id
 * @property int $order_id
 * @property array<array-key, mixed>|null $order_item_ids
 * @property int|null $person_id
 * @property string|null $patient_name
 * @property string $file_name
 * @property string $file_path
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\AfbDispatch $dispatch
 * @property-read \App\Models\Order $order
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @method static \Database\Factories\AfbPersonDocumentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereAfbDispatchId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereFileName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereFilePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereOrderItemIds($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument wherePatientName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AfbPersonDocument whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAfbPersonDocument {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $user_id
 * @property string $feedback
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $included_in_generation_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $subject
 * @property-read \Webkul\User\Models\User $user
 * @method static \Database\Factories\AiFeedbackFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereFeedback($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereIncludedInGenerationAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereSubjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereSubjectType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiFeedback withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAiFeedback {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $summary
 * @property string|null $next_action_title
 * @property string|null $next_action_reason
 * @property string|null $priority
 * @property array<array-key, mixed>|null $highlights
 * @property array<array-key, mixed>|null $attention_points
 * @property \Illuminate\Support\Carbon|null $generated_at
 * @property string|null $model
 * @property string|null $prompt_version
 * @property string $status
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AiSummaryGeneration> $generations
 * @property-read int|null $generations_count
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $subject
 * @method static \Database\Factories\AiSummaryFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereAttentionPoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereGeneratedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereHighlights($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereLastError($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereNextActionReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereNextActionTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary wherePriority($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary wherePromptVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereSubjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereSubjectType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereSummary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummary whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAiSummary {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $ai_summary_id
 * @property string $status
 * @property string|null $input_hash
 * @property array<array-key, mixed>|null $context_snapshot
 * @property string|null $raw_response
 * @property array<array-key, mixed>|null $parsed_response
 * @property string|null $model
 * @property string $prompt_version
 * @property int|null $tokens_input
 * @property int|null $tokens_output
 * @property int|null $duration_ms
 * @property string|null $error_message
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $subject
 * @property-read \App\Models\AiSummary|null $summary
 * @method static \Database\Factories\AiSummaryGenerationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereAiSummaryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereContextSnapshot($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereDurationMs($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereInputHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereParsedResponse($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration wherePromptVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereRawResponse($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereSubjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereSubjectType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereTokensInput($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereTokensOutput($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AiSummaryGeneration whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAiSummaryGeneration {}
}

namespace App\Models{
/**
 * @property string $id
 * @property string|null $name
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property string|null $description
 * @property bool $deleted
 * @property string|null $team_id
 * @property string|null $team_set_id
 * @property string|null $comment_clinic
 * @property int|null $height
 * @property int|null $weight
 * @property bool|null $metals
 * @property string|null $metals_notes
 * @property bool|null $medications
 * @property string|null $medications_notes
 * @property bool|null $glaucoma
 * @property string|null $glaucoma_notes
 * @property bool|null $claustrophobia
 * @property bool|null $dormicum
 * @property string|null $dormicum_notes
 * @property bool|null $heart_surgery
 * @property string|null $heart_surgery_notes
 * @property bool|null $implant
 * @property string|null $implant_notes
 * @property bool|null $surgeries
 * @property string|null $surgeries_notes
 * @property string|null $remarks
 * @property bool|null $hereditary_heart
 * @property string|null $hereditary_heart_notes
 * @property bool|null $hereditary_vascular
 * @property string|null $hereditary_vascular_notes
 * @property bool|null $hereditary_tumors
 * @property string|null $hereditary_tumors_notes
 * @property bool|null $allergies
 * @property string|null $allergies_notes
 * @property bool|null $back_problems
 * @property string|null $back_problems_notes
 * @property bool|null $heart_problems
 * @property string|null $heart_problems_notes
 * @property bool|null $smoking
 * @property string|null $smoking_notes
 * @property bool|null $diabetes
 * @property bool $spijsverteringsklachten
 * @property string|null $digestive_complaints_notes
 * @property string|null $diabetes_notes
 * @property bool|null $infectious_disease
 * @property string|null $infectious_disease_notes
 * @property bool|null $digestive_problems
 * @property string|null $digestive_problems_notes
 * @property string|null $heart_attack_risk
 * @property bool|null $active
 * @property int|null $lead_id
 * @property int|null $sales_id
 * @property int|null $order_id
 * @property int|null $person_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read string|null $gvl_form_link
 * @property-read \App\Enums\FormStatus|null $gvl_form_status
 * @property-read \App\Enums\FormType|null $gvl_form_type
 * @property-read string $label
 * @property-read \App\Models\AnamnesisGvlForm|null $latest_gvl_form
 * @property-read string $source_level
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AnamnesisGvlForm> $gvlForms
 * @property-read int|null $gvl_forms_count
 * @property-read \Webkul\Lead\Models\Lead|null $lead
 * @property-read \App\Models\Order|null $order
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @property-read \App\Models\SalesLead|null $sales
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\AnamnesisFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis forOrder(\App\Models\Order $order)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereAllergies($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereAllergiesNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereBackProblems($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereBackProblemsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereClaustrophobia($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereCommentClinic($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDeleted($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDiabetes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDiabetesNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDigestiveComplaintsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDigestiveProblems($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDigestiveProblemsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDormicum($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereDormicumNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereGlaucoma($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereGlaucomaNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeartAttackRisk($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeartProblems($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeartProblemsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeartSurgery($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeartSurgeryNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryHeart($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryHeartNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryTumors($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryTumorsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryVascular($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereHereditaryVascularNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereImplant($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereImplantNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereInfectiousDisease($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereInfectiousDiseaseNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereMedications($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereMedicationsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereMetals($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereMetalsNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereRemarks($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSalesId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSmoking($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSmokingNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSpijsverteringsklachten($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSurgeries($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereSurgeriesNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereTeamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereTeamSetId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Anamnesis whereWeight($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAnamnesis {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $anamnesis_id
 * @property string|null $gvl_form_id
 * @property \App\Enums\FormStatus|null $gvl_form_status
 * @property \Carbon\CarbonImmutable|null $completed_at
 * @property \Carbon\CarbonImmutable|null $withdrawn_at
 * @property \DateTimeInterface|string|null|null $deadline_at
 * @property \App\Enums\FormType $gvl_form_type
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int $duplicate_seq
 * @property string|null $open_slot
 * @property-read \App\Models\Anamnesis $anamnesis
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read string|null $gvl_form_link
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereAnamnesisId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereDeadlineAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereDuplicateSeq($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereGvlFormId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereGvlFormStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereGvlFormType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereOpenSlot($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AnamnesisGvlForm whereWithdrawnAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAnamnesisGvlForm {}
}

namespace App\Models{
/**
 * Outcome of the Herniapoli doctor's assessment on a sale ("Uitkomst beoordeling"), managed in settings.
 *
 * `code` is stored in salesleads.assessment_outcome and joined by the analytics sync
 * (database/analytics/003_sync_procedure.sql, fact_hernia_traject): it is immutable after creation.
 *
 * @property int $id
 * @property string $code Stored in salesleads.assessment_outcome; immutable
 * @property string $label
 * @property bool $is_surgery_advice
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\AssessmentOutcomeFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome ordered()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereIsSurgeryAdvice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereLabel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentOutcome whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperAssessmentOutcome {}
}

namespace App\Models{
/**
 * @property int $id
 * @property \App\Enums\CallStatus|string $status
 * @property string|null $omschrijving
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int $activity_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\Activity\Models\Activity $activity
 * @property-read \App\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereOmschrijving($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CallStatus whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperCallStatus {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $registration_form_clinic_name
 * @property string|null $website_url
 * @property string|null $external_id
 * @property bool $is_active
 * @property \Illuminate\Database\Eloquent\Collection<int, \Webkul\Email\Models\Email> $emails
 * @property array<array-key, mixed>|null $phones
 * @property int|null $visit_address_id
 * @property int|null $postal_address_id
 * @property bool $is_postal_address_same_as_visit_address
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Activity\Models\Activity> $activities
 * @property-read int|null $activities_count
 * @property-read \App\Models\Address|null $address
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AfbDispatch> $afbDispatches
 * @property-read int|null $afb_dispatches_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AfbPersonDocument> $afbPersonDocuments
 * @property-read int|null $afb_person_documents_count
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ClinicDepartment> $departments
 * @property-read int|null $departments_count
 * @property-read int|null $emails_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PartnerProduct> $partnerProducts
 * @property-read int|null $partner_products_count
 * @property-read \App\Models\Address|null $postalAddress
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Resource> $resources
 * @property-read int|null $resources_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @property-read \App\Models\Address|null $visitAddress
 * @method static \Database\Factories\ClinicFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereEmails($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereIsPostalAddressSameAsVisitAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic wherePhones($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic wherePostalAddressId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereRegistrationFormClinicName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereVisitAddressId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Clinic whereWebsiteUrl($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperClinic {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $clinic_id
 * @property string $name
 * @property string|null $description
 * @property string|null $order_confirmation_note
 * @property string|null $email
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Clinic $clinic
 * @method static \Database\Factories\ClinicDepartmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereOrderConfirmationNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ClinicDepartment whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperClinicDepartment {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\User\Models\Group> $groups
 * @property-read int|null $groups_count
 * @method static \Database\Factories\DepartmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Department whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperDepartment {}
}

namespace App\Models{
/**
 * Document type for file activities, shared by the clinic and patient portal.
 *
 * `key` is only set for the system types recognized in code (see KEY_* constants below);
 * it is immutable and the admin screen never exposes it as an editable field.
 *
 * @property int $id
 * @property string|null $key Immutable; only set for system types recognized in code
 * @property string $name
 * @property string|null $description
 * @property bool $show_in_clinic_portal
 * @property bool $show_in_patient_portal
 * @property int $sort_order
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Activity\Models\Activity> $activities
 * @property-read int|null $activities_count
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType assignable()
 * @method static \Database\Factories\DocumentTypeFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType ordered()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereShowInClinicPortal($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereShowInPatientPortal($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DocumentType whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperDocumentType {}
}

namespace App\Models{
/**
 * @property int $id
 * @property \App\Enums\DuplicateEntityType $entity_type
 * @property int $entity_id_1
 * @property int $entity_id_2
 * @property string|null $reason
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereEntityId1($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereEntityId2($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereEntityType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DuplicateFalsePositive whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperDuplicateFalsePositive {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $sync_type
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property int $processed_count
 * @property int $error_count
 * @property string|null $error_message
 * @property array<array-key, mixed>|null $metadata
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereErrorCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereMetadata($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereProcessedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereSyncType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EmailLog whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperEmailLog {}
}

namespace App\Models{
/**
 * Kopie van de antwoorden uit de Forms-app die nodig zijn om met de anamnese te vergelijken.
 *
 * @property int $id
 * @property string $gvl_form_id
 * @property \App\Enums\FormType $form_type
 * @property array<array-key, mixed> $answers
 * @property \Carbon\CarbonImmutable $fetched_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Database\Factories\GvlFormAnswerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereFetchedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereFormType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereGvlFormId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GvlFormAnswer whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperGvlFormAnswer {}
}

namespace App\Models{
/**
 * Health insurer a person can be insured with, managed in settings.
 *
 * Insurers are never deleted and `code` never changes: renaming or deactivating keeps every existing
 * link and all history (the history stores the name as it was at that moment).
 *
 * @property int $id
 * @property string $code Stable key of the starter list; immutable
 * @property string $name
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Contact\Models\Person> $persons
 * @property-read int|null $persons_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HealthInsurer whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperHealthInsurer {}
}

namespace App\Models{
/**
 * An info card (ticket #282): a stable identity with name, template and product/group links. Content, status and
 * versions live per language in {@see InfoCardVariant}. A card counts for orders once at least one language is
 * published; drafts never reach an order or a patient. Times are UTC.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description Versleuteld
 * @property \App\Enums\InfoCardTemplate $template
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Product\Models\ProductGroup> $productGroups
 * @property-read int|null $product_groups_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Product\Models\Product> $products
 * @property-read int|null $products_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\InfoCardVariant> $variants
 * @property-read int|null $variants_count
 * @method static \Database\Factories\InfoCardFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard published()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereTemplate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCard whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInfoCard {}
}

namespace App\Models{
/**
 * A read registration of one published info card version by a patient or delegate in one sale (ticket #789). Not proof
 * of understanding or consent, and apart from access logging. Append-only: earlier registrations stay, so a row is never
 * changed or deleted by the application.
 *
 * @property int $id
 * @property int $person_id Patiënt (dossierhouder)
 * @property int $sales_lead_id
 * @property int $info_card_version_id
 * @property int|null $actor_person_id Wie registreerde: de patiënt of de gemachtigde
 * @property string $relation self of delegate
 * @property int|null $patient_mandate_id
 * @property \Carbon\CarbonImmutable $read_at
 * @property-read \App\Models\InfoCardVersion $version
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereActorPersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereInfoCardVersionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead wherePatientMandateId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereReadAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereRelation($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardRead whereSalesLeadId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInfoCardRead {}
}

namespace App\Models{
/**
 * One language of an info card: the draft (editable, never shown to patients) and its published versions. Editing after
 * a publication only changes the draft; the latest version stays active until the next publication.
 *
 * @property int $id
 * @property int $info_card_id
 * @property string $language
 * @property string|null $draft_content Versleuteld
 * @property bool $has_draft_changes Concept wijkt af van de laatste publicatie
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\InfoCard $infoCard
 * @property-read \App\Models\InfoCardVersion|null $latestVersion
 * @property-read \Webkul\User\Models\User|null $updater
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\InfoCardVersion> $versions
 * @property-read int|null $versions_count
 * @method static \Database\Factories\InfoCardVariantFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereDraftContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereHasDraftChanges($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereInfoCardId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereLanguage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVariant whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInfoCardVariant {}
}

namespace App\Models{
/**
 * A published content version of one language of an info card. Append-only: a version is never changed or deleted, so
 * the content history stays available for CRM management and for read registration per version in #789.
 *
 * @property int $id
 * @property int $info_card_variant_id
 * @property int $version
 * @property string $content Versleuteld
 * @property bool $is_relevant_change
 * @property int|null $published_by
 * @property string|null $published_by_name Naam op het moment van publiceren
 * @property \Carbon\CarbonImmutable $published_at
 * @property-read \App\Models\InfoCardVariant $variant
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion whereContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion whereInfoCardVariantId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion whereIsRelevantChange($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion wherePublishedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion wherePublishedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion wherePublishedByName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InfoCardVersion whereVersion($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInfoCardVersion {}
}

namespace App\Models\Inkoop{
/**
 * @property int $id
 * @property int $clinic_id
 * @property int|null $activity_id
 * @property string|null $invoice_number
 * @property \Illuminate\Support\Carbon|null $invoice_date
 * @property numeric|null $total_amount
 * @property string $pdf_path
 * @property string|null $filename
 * @property string|null $name
 * @property \Illuminate\Support\Carbon|null $reference_date
 * @property \App\Enums\Inkoop\InkoopInvoiceParser|null $parser
 * @property array<array-key, mixed>|null $parse_warnings
 * @property \App\Enums\Inkoop\InkoopInvoiceStatus $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\Activity\Models\Activity|null $activity
 * @property-read \App\Models\Clinic $clinic
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read string|null $supplier_type
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inkoop\InkoopInvoiceItem> $invoiceItems
 * @property-read int|null $invoice_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inkoop\InkoopInvoiceItem> $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inkoop\InkoopPerson> $persons
 * @property-read int|null $persons_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereFilename($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereInvoiceDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereInvoiceNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereParseWarnings($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereParser($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice wherePdfPath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereReferenceDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereTotalAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoice whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInkoopInvoice {}
}

namespace App\Models\Inkoop{
/**
 * models scanned from invoice as pdf
 *
 * @property int $id
 * @property int $clinic_id
 * @property int $inkoop_invoice_id
 * @property int|null $person_id
 * @property string $description
 * @property numeric $quantity
 * @property numeric|null $unit_price
 * @property numeric|null $total_price
 * @property string|null $name
 * @property \Illuminate\Support\Carbon|null $date
 * @property float|null $price
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Clinic $clinic
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inkoop\InkoopInvoiceItemCrmProduct> $crmProducts
 * @property-read int|null $crm_products_count
 * @property-read string $crm_id
 * @property-read string $crm_status
 * @property mixed $invoice_id
 * @property-read \App\Models\Inkoop\InkoopInvoice $invoice
 * @property-read \App\Models\Inkoop\InkoopPerson|null $person
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Product\Models\Product> $products
 * @property-read int|null $products_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereInkoopInvoiceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem wherePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereTotalPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereUnitPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItem whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInkoopInvoiceItem {}
}

namespace App\Models\Inkoop{
/**
 * relation between scanned invoice items and CRM products, to link them together
 *
 * @property int $id
 * @property int|null $clinic_id
 * @property int $inkoop_invoice_item_id
 * @property int|null $product_id
 * @property string|null $crm_id
 * @property string|null $crm_status
 * @property numeric|null $purchase_price
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Clinic|null $clinic
 * @property mixed $invoice_item_id
 * @property-read \App\Models\Inkoop\InkoopInvoiceItem $invoiceItem
 * @property-read \App\Models\Inkoop\InkoopInvoiceItem $item
 * @property-read \Webkul\Product\Models\Product|null $product
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereCrmId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereCrmStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereInkoopInvoiceItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct wherePurchasePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopInvoiceItemCrmProduct whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInkoopInvoiceItemCrmProduct {}
}

namespace App\Models\Inkoop{
/**
 * @property int $id
 * @property int $clinic_id
 * @property int $invoice_id
 * @property string|null $name
 * @property string|null $external_id
 * @property string|null $firstname
 * @property string|null $lastname
 * @property \Illuminate\Support\Carbon|null $birthday
 * @property string|null $crm_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Clinic $clinic
 * @property-read mixed $producten
 * @property-read \App\Models\Inkoop\InkoopInvoice $invoice
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Inkoop\InkoopInvoiceItem> $invoiceItems
 * @property-read int|null $invoice_items_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereBirthday($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereCrmId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereFirstname($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereInvoiceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereLastname($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InkoopPerson whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperInkoopPerson {}
}

namespace App\Models{
/**
 * Business history of the insurer and policy number of a person and the reimbursement of an order.
 *
 * Patient related: old and new value are encrypted (JSON) the same way as the BSN, and rows are never
 * changed or deleted by the application. Insurer names are stored as they were at that moment.
 *
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $sequence
 * @property string $field
 * @property string|null $old_value Encrypted JSON
 * @property string|null $new_value Encrypted JSON
 * @property int|null $actor_id
 * @property string $actor
 * @property string $channel
 * @property string $occurred_at UTC
 * @property string $previous_hash
 * @property string $hash
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereActor($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereActorId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereChannel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereField($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereNewValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereOccurredAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereOldValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory wherePreviousHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereSequence($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereSubjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InsuranceHistory whereSubjectType($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperInsuranceHistory {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $lead_id
 * @property string $key
 * @property string|null $value
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Webkul\Lead\Models\Lead|null $lead
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadMarketingData whereValue($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperLeadMarketingData {}
}

namespace App\Models{
/**
 * @property int $lead_id
 * @property int $person_id
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadPerson newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadPerson newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadPerson query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadPerson whereLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeadPerson wherePersonId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperLeadPerson {}
}

namespace App\Models{
/**
 * Reason why a lead, sale or order was lost, managed in settings by a global admin.
 *
 * `code` is stored in the `lost_reason` columns and read by the analytics sync
 * (database/analytics/003_sync_procedure.sql): it is immutable and reasons are never deleted.
 * App\Enums\LostReason only holds the initial list and the codes the application sets itself.
 *
 * @property int $id
 * @property string $code Stored in lost_reason of leads, salesleads and orders; immutable
 * @property string $label
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereLabel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LostReason whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperLostReason {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string|null $external_id
 * @property string $order_number
 * @property string|null $invoice_number
 * @property bool $is_business
 * @property int|null $organization_id
 * @property string $title
 * @property int $sales_lead_id
 * @property int|null $user_id
 * @property int|null $clinic_coordinator_user_id
 * @property bool $combine_order
 * @property numeric $total_price
 * @property string|null $confirmation_letter_content
 * @property int|null $pipeline_stage_id
 * @property string|null $lost_reason
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $first_examination_at
 * @property string|null $first_examination_time
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property string|null $insurance_reimbursement
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\OrderItem> $activeOrderItems
 * @property-read int|null $active_order_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Activity\Models\Activity> $activities
 * @property-read int|null $activities_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AfbPersonDocument> $afbPersonDocuments
 * @property-read int|null $afb_person_documents_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AiFeedback> $aiFeedback
 * @property-read int|null $ai_feedback_count
 * @property-read \App\Models\AiSummary|null $aiSummary
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Anamnesis> $anamnesisRecords
 * @property-read int|null $anamnesis_records_count
 * @property-read \App\Models\User|null $clinicCoordinator
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read mixed $anamnesis
 * @property-read string|null $lost_reason_label
 * @property-read string $name
 * @property-read int $open_activities_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\InfoCard> $infoCards
 * @property-read int|null $info_cards_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\OrderCheck> $orderChecks
 * @property-read int|null $order_checks_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\OrderItem> $orderItems
 * @property-read int|null $order_items_count
 * @property-read \Webkul\Contact\Models\Organization|null $organization
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\OrderPayment> $payments
 * @property-read int|null $payments_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\OrderPersonConfirmation> $personConfirmations
 * @property-read int|null $person_confirmations_count
 * @property-read \App\Models\SalesLead $salesLead
 * @property-read \Webkul\Lead\Models\Stage|null $stage
 * @property-read \Webkul\User\Models\User|null $updater
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order appointmentEligible()
 * @method static \Database\Factories\OrderFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order forPerson(\Webkul\Contact\Models\Person $person)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order inOpenStage()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereClinicCoordinatorUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereClosedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereCombineOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereConfirmationLetterContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereFirstExaminationAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereFirstExaminationTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereInsuranceReimbursement($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereInvoiceNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereIsBusiness($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereLostReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereOrderNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereOrganizationId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order wherePipelineStageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereSalesLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereTotalPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereUserId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperOrder {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $order_id
 * @property string $name
 * @property bool $done
 * @property bool $removable
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\Order $order
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereDone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereRemovable($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderCheck whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperOrderCheck {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string|null $external_id
 * @property int $order_id
 * @property int $sort_order
 * @property int $product_id
 * @property int|null $partner_product_id
 * @property int|null $resource_type_id
 * @property string|null $name
 * @property string|null $description
 * @property string|null $afb_description
 * @property int $person_id
 * @property int $quantity
 * @property numeric $total_price
 * @property string|null $currency
 * @property \App\Enums\OrderItemStatus $status
 * @property bool $lost_with_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read string $can_plan
 * @property-read \App\Models\PurchasePrice|null $invoicePurchasePrice
 * @property-read \App\Models\Order $order
 * @property-read \App\Models\PartnerProduct|null $partnerProduct
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @property-read \Webkul\Product\Models\Product $product
 * @property-read \App\Models\PurchasePrice|null $purchasePrice
 * @property-read \App\Models\ResourceOrderItem|null $resourceOrderItem
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ResourceOrderItem> $resourceOrderItems
 * @property-read int|null $resource_order_items_count
 * @property-read \App\Models\ResourceType|null $resourceType
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\OrderItemFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem forOrderAndNotLost(string $orderId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem notLost()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereAfbDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereLostWithOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem wherePartnerProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereResourceTypeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereTotalPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderItem withPartnerProductCount()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperOrderItem {}
}

namespace App\Models{
/**
 * Patient Payments
 *
 * @property int $id
 * @property int $order_id
 * @property numeric $amount
 * @property \App\Enums\PaymentType $type
 * @property \App\Enums\PaymentMethod $method
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property string $currency
 * @property bool $auto_created
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\Order $order
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereAutoCreated($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereMethod($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment wherePaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPayment whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperOrderPayment {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $order_id
 * @property int $person_id
 * @property string|null $confirmation_letter_content
 * @property \Illuminate\Support\Carbon|null $email_sent_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Order $order
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereConfirmationLetterContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereEmailSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OrderPersonConfirmation whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperOrderPersonConfirmation {}
}

namespace App\Models{
/**
 * Note; sales prices only used as back-up. Use Product sales price
 *
 * @property int $id
 * @property int|null $product_id
 * @property string $currency
 * @property numeric $sales_price
 * @property numeric|null $related_sales_price
 * @property string $name
 * @property string|null $external_id
 * @property bool $active
 * @property string|null $description
 * @property string|null $discount_info
 * @property int|null $resource_type_id
 * @property string|null $clinic_description
 * @property int|null $duration
 * @property array<array-key, mixed>|null $reporting
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Clinic> $clinics
 * @property-read int|null $clinics_count
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\Product\Models\Product|null $product
 * @property-read \App\Models\PurchasePrice|null $purchasePrice
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PartnerProduct> $relatedProducts
 * @property-read int|null $related_products_count
 * @property-read \App\Models\PurchasePrice|null $relatedPurchasePrice
 * @property-read \App\Models\ResourceType|null $resourceType
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Resource> $resources
 * @property-read int|null $resources_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct bookable()
 * @method static \Database\Factories\PartnerProductFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct forClinicAndProduct(int $clinicId, int $productId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereClinicDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereDiscountInfo($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereDuration($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereRelatedSalesPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereReporting($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereResourceTypeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereSalesPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartnerProduct withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPartnerProduct {}
}

namespace App\Models{
/**
 * A contact a patient saved to pick a recipient from (ticket PatientPortaal 24). A contact never gives access and says
 * nothing about whether the address has an account. A mandate keeps its own copy of the name and address, so changing
 * or deleting a contact never changes who has access.
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string $email
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PatientMandate> $openMandates
 * @property-read int|null $open_mandates_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientAddressBookContact whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientAddressBookContact {}
}

namespace App\Models{
/**
 * A request of a patient to change the login address of the portal account (ticket PatientPortaal 30). The old address
 * stays the login until the new one is confirmed with the token from the mail. Rules in
 * {@see PatientEmailChangeService}.
 *
 * @property int $id
 * @property int $person_id
 * @property string $new_email
 * @property string|null $old_email Loginadres vóór de wijziging, gezet bij bevestigen
 * @property string $token_hash
 * @property \App\Enums\PatientEmailChangeStatus $status pending, completed, cancelled, expired, superseded, sync_failed
 * @property \Carbon\CarbonImmutable $expires_at
 * @property \Carbon\CarbonImmutable|null $completed_at
 * @property \Carbon\CarbonImmutable|null $cancelled_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @method static \Database\Factories\PatientEmailChangeRequestFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereCancelledAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereNewEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereOldEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientEmailChangeRequest whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientEmailChangeRequest {}
}

namespace App\Models{
/**
 * A mandate (machtiging, ticket PatientPortaal 23): a patient (person_id) gives one other portal user
 * (recipient_person_id) limited access to one sale. The invitation is the phase before acceptance.
 *
 * Not the same as:
 * - consent (toestemming): agreeing to an exchange of data, gives no portal access (ticket 25);
 * - share: access to single documents (ticket 26).
 *
 * @property int $id
 * @property int $person_id Dossierhouder
 * @property int $sales_lead_id
 * @property int|null $recipient_person_id Gemachtigde, pas na acceptatie
 * @property int|null $address_book_contact_id
 * @property string $recipient_name
 * @property string $recipient_email
 * @property string $purpose Versleuteld
 * @property array<array-key, mixed> $permissions
 * @property bool $can_act
 * @property string $token_hash
 * @property \Carbon\CarbonImmutable $invitation_expires_at
 * @property \Carbon\CarbonImmutable|null $valid_until UTC; null: until revoked
 * @property \Carbon\CarbonImmutable|null $accepted_at
 * @property \Carbon\CarbonImmutable|null $declined_at
 * @property \Carbon\CarbonImmutable|null $cancelled_at
 * @property \Carbon\CarbonImmutable|null $revoked_at
 * @property \Carbon\CarbonImmutable|null $last_reminded_at UTC; last reminder to the patient
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @property-read \Webkul\Contact\Models\Person|null $recipient
 * @property-read \App\Models\SalesLead $salesLead
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate active()
 * @method static \Database\Factories\PatientMandateFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate open()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereAcceptedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereAddressBookContactId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereCanAct($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereCancelledAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereDeclinedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereInvitationExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereLastRemindedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate wherePermissions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate wherePurpose($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereRecipientEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereRecipientName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereRecipientPersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereRevokedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereSalesLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMandate whereValidUntil($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientMandate {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int|null $activity_id
 * @property int|null $attachment_activity_id
 * @property int $person_id
 * @property int|null $delegate_person_id Gemachtigde die het bericht namens person_id stuurde
 * @property \App\Enums\PatientMessageSenderType $sender_type
 * @property int|null $sender_id
 * @property string $body
 * @property int|null $sales_lead_id
 * @property bool $is_read
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Webkul\Activity\Models\Activity|null $activity
 * @property-read \Webkul\Activity\Models\Activity|null $attachmentActivity
 * @property-read \Webkul\Contact\Models\Person|null $delegatePerson
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @property-read \App\Models\SalesLead|null $salesLead
 * @property-read \Webkul\User\Models\User|null $sender
 * @method static \Database\Factories\PatientMessageFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereAttachmentActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereDelegatePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereIsRead($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereSalesLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereSenderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereSenderType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessage whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientMessage {}
}

namespace App\Models{
/**
 * Category a patient picks for a portal chat message. Never deleted: inactive ones keep old messages valid.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 * @property int $sort_order
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory active()
 * @method static \Database\Factories\PatientMessageCategoryFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientMessageCategory whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientMessageCategory {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $patient_id
 * @property bool $dismissable
 * @property string $title
 * @property string|null $summary
 * @property array<array-key, mixed>|null $entity_names
 * @property \App\Enums\NotificationReferenceType $reference_type
 * @property int $reference_id
 * @property \Illuminate\Support\Carbon|null $read_at
 * @property \Illuminate\Support\Carbon|null $dismissed_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $last_notified_by_email_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\Contact\Models\Person|null $patient
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\PatientNotificationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification forMailNotification()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification forPatient(int $patientId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereDismissable($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereDismissedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereEntityNames($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereLastNotifiedByEmailAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification wherePatientId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereReadAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereReferenceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereReferenceType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereSummary($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientNotification whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientNotification {}
}

namespace App\Models{
/**
 * A share (ticket PatientPortaal 26): a patient (person_id) shares single published documents with a self-chosen
 * recipient, who opens them without an account through a link and a one-time code. Only view or download, never more.
 *
 * Not the same as a mandate ({@see PatientMandate}: access to a sale for another portal user) or consent. Link token,
 * code and access token are stored only as hash. All times are UTC.
 *
 * @property int $id
 * @property int $person_id Patiënt die deelt
 * @property int|null $address_book_contact_id
 * @property string $recipient_name
 * @property string $recipient_email
 * @property string|null $purpose Versleuteld
 * @property array<array-key, mixed> $actions
 * @property string $token_hash
 * @property \Carbon\CarbonImmutable $valid_until
 * @property \Carbon\CarbonImmutable $confirmed_at
 * @property \Carbon\CarbonImmutable|null $revoked_at
 * @property string|null $code_hash
 * @property \Carbon\CarbonImmutable|null $code_expires_at
 * @property int $code_failed_attempts
 * @property string|null $access_token_hash
 * @property \Carbon\CarbonImmutable|null $access_expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PatientShareDocument> $documents
 * @property-read int|null $documents_count
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare active()
 * @method static \Database\Factories\PatientShareFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereAccessExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereAccessTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereActions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereAddressBookContactId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereCodeExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereCodeFailedAttempts($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereCodeHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereConfirmedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare wherePurpose($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereRecipientEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereRecipientName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereRevokedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare whereValidUntil($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShare withStatus(\App\Enums\PatientShareStatus $status)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientShare {}
}

namespace App\Models{
/**
 * One shared document (an activity_files row: the published version at the moment of sharing) of a {@see PatientShare}.
 *
 * No foreign key to the file: the share stays readable when the file is deleted; the document is then unavailable.
 *
 * @property int $id
 * @property int $patient_share_id
 * @property int $activity_file_id Gedeelde versie; geen FK, de share blijft na verwijderen
 * @property int $activity_id
 * @property int|null $sales_lead_id Sale bij het delen, voor het filter
 * @property-read \Webkul\Activity\Models\File|null $file
 * @property-read \App\Models\PatientShare $share
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument whereActivityFileId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument whereActivityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument wherePatientShareId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PatientShareDocument whereSalesLeadId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPatientShareDocument {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $person_id
 * @property string $key
 * @property array<array-key, mixed> $value
 * @property string $value_type
 * @property bool $is_system_managed
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read mixed|null $typed_value
 * @property-read \Webkul\Contact\Models\Person|null $person
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereIsSystemManaged($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference wherePersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PersonPreference whereValueType($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPersonPreference {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string|null $external_id
 * @property string|null $description
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\ProductTypeFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProductType whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperProductType {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $priceable_type
 * @property int $priceable_id
 * @property \App\Enums\PurchasePriceType $type
 * @property numeric|null $purchase_price_misc
 * @property numeric|null $purchase_price_doctor
 * @property numeric|null $purchase_price_cardiology
 * @property numeric|null $purchase_price_clinic
 * @property numeric|null $purchase_price_radiology
 * @property numeric|null $purchase_price
 * @property bool $force_received
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $priceable
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice whereForceReceived($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePriceableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePriceableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePriceCardiology($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePriceClinic($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePriceDoctor($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePriceMisc($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice wherePurchasePriceRadiology($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PurchasePrice whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperPurchasePrice {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string|null $external_id
 * @property int $resource_type_id
 * @property int|null $clinic_department_id
 * @property bool $is_active
 * @property bool $allow_outside_availability
 * @property string|null $notes
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \App\Models\Clinic|null $clinic
 * @property-read \App\Models\ClinicDepartment|null $clinicDepartment
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PartnerProduct> $partnerProducts
 * @property-read int|null $partner_products_count
 * @property-read \App\Models\ResourceType $resourceType
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Shift> $shifts
 * @property-read int|null $shifts_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource activeWithActiveClinic()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource artsen()
 * @method static \Database\Factories\ResourceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereAllowOutsideAvailability($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereClinicDepartmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereResourceTypeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Resource whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperResource {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $resource_id
 * @property int $orderitem_id
 * @property \Illuminate\Support\Carbon $from
 * @property \Illuminate\Support\Carbon $to
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\OrderItem $orderItem
 * @property-read \App\Models\Resource $resource
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\ResourceOrderItemFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem forAfbDispatch()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem onDate(\Carbon\Carbon $date)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem onOrderItemId(string $orderItemId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereFrom($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereOrderitemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereResourceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereTo($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceOrderItem whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperResourceOrderItem {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string|null $external_id
 * @property string|null $description
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\ResourceTypeFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ResourceType whereUpdatedBy($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperResourceType {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $lost_reason
 * @property string|null $assessment_outcome App\Enums\AssessmentOutcome — Herniapoli uitkomst beoordeling
 * @property bool $additional_research_required Herniapoli: aanvullend onderzoek vereist; alleen ja t/m "Gepland voor aanvullend onderzoek"
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property int $pipeline_stage_id
 * @property int|null $lead_id
 * @property int|null $department_id
 * @property int|null $quote_id
 * @property int|null $user_id
 * @property int|null $doctor_user_id Behandelend arts (rol Arts); alleen Herniapoli, optioneel
 * @property int|null $contact_person_id
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Activity\Models\Activity> $activities
 * @property-read int|null $activities_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AiFeedback> $aiFeedback
 * @property-read int|null $ai_feedback_count
 * @property-read \App\Models\AiSummary|null $aiSummary
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Anamnesis> $anamnesisRecords
 * @property-read int|null $anamnesis_records_count
 * @property-read \App\Models\AssessmentOutcome|null $assessmentOutcome
 * @property-read \Webkul\Contact\Models\Person|null $contactPerson
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\Department|null $department
 * @property-read \App\Models\User|null $doctor
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Email\Models\Email> $emails
 * @property-read int|null $emails_count
 * @property-read mixed $anamnesis
 * @property-read int|null $days_until_due_date
 * @property-read int $duplicates_count
 * @property-read bool $has_diagnosis_form
 * @property-read bool $has_duplicates
 * @property-read string|null $lost_reason_label
 * @property-read string|null $mri_status
 * @property-read string|null $mri_status_label
 * @property-read int $open_activities_count
 * @property-read int|null $persons_count
 * @property-read int $rotten_days
 * @property-read int $unread_emails_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SalesLeadRelation> $incomingRelations
 * @property-read int|null $incoming_relations_count
 * @property-read \Webkul\Lead\Models\Lead|null $lead
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SalesLead> $linkedHerniaSales
 * @property-read int|null $linked_hernia_sales_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SalesLead> $linkedPreventieSales
 * @property-read int|null $linked_preventie_sales_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Order> $orders
 * @property-read int|null $orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SalesLeadRelation> $outgoingRelations
 * @property-read int|null $outgoing_relations_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Contact\Models\Person> $persons
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SalesLead> $referredFromPreventieSales
 * @property-read int|null $referred_from_preventie_sales_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SalesLead> $referredHerniaSales
 * @property-read int|null $referred_hernia_sales_count
 * @property-read \Webkul\Lead\Models\Stage|null $stage
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Webkul\Activity\Models\Activity> $teamChatMessages
 * @property-read int|null $team_chat_messages_count
 * @property-read \Webkul\User\Models\User|null $updater
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead closedStage(bool $closed = true)
 * @method static \Database\Factories\SalesLeadFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead forPerson(\Webkul\Contact\Models\Person $person)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead forPortalDoctor(\Webkul\User\Models\User $doctor)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead resolveDepartment(int $salesId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereAdditionalResearchRequired($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereAssessmentOutcome($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereClosedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereContactPersonId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereDepartmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereDoctorUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereLeadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereLostReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead wherePersonNameMatches(?string $term)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead wherePipelineStageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereQuoteId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLead withStageEnteredAt()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperSalesLead {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $source_saleslead_id
 * @property int $target_saleslead_id
 * @property string $relation_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\SalesLead $sourceSalesLead
 * @property-read \App\Models\SalesLead $targetSalesLead
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereRelationType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereSourceSalesleadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereTargetSalesleadId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SalesLeadRelation whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperSalesLeadRelation {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $resource_id
 * @property string|null $notes
 * @property bool $available
 * @property \Illuminate\Support\Carbon|null $period_start
 * @property \Illuminate\Support\Carbon|null $period_end
 * @property array<array-key, mixed>|null $weekday_time_blocks
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Webkul\User\Models\User|null $creator
 * @property-read \App\Models\Resource $resource
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\ShiftFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereAvailable($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift wherePeriodEnd($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift wherePeriodStart($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereResourceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Shift whereWeekdayTimeBlocks($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperShift {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string|null $external_id
 * @property string|null $keycloak_user_id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $email
 * @property string|null $password
 * @property int $status
 * @property string|null $view_permission
 * @property string|null $signature
 * @property int $role_id
 * @property int|null $resource_id
 * @property int|null $clinic_id
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $last_login_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property string|null $image
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read \Webkul\User\Models\User|null $creator
 * @property string $name
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Webkul\User\Models\Role $role
 * @property-read \Webkul\User\Models\User|null $updater
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereClinicId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereExternalId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereFirstName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereKeycloakUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLastLoginAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLastName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereResourceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRoleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereSignature($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereViewPermission($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	class IdeHelperUser {}
}

