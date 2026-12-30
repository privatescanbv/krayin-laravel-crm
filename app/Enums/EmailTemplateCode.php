<?php

namespace App\Enums;

/**
 * These templates are used in the code base.
 * So if you change them in the seeder..just change the value here to keep the same match
 */
enum EmailTemplateCode: string
{
    case PATIENT_PORTAL_NOTIFICATION = 'patient-portal-notification';
    case PATIENT_PORTAL_NOTIFICATION_NEW_CONTENT = 'patient-portal-notification-new-content';
    case CREATE_USER = 'create-user';
    case PATIENT_FORGOT_PASSWORD = 'patient-forgot-password';
    case PATIENT_MANDATE_INVITATION = 'patient-mandate-invitation';
    case PATIENT_MANDATE_INVITATION_NEW_ACCOUNT = 'patient-mandate-invitation-new-account';
    case PATIENT_MANDATE_REMINDER = 'patient-mandate-reminder';
    case PATIENT_SHARE_INVITATION = 'patient-share-invitation';
    case PATIENT_EMAIL_CHANGE_CONFIRMATION = 'patient-email-change-confirmation';
    case PATIENT_EMAIL_CHANGED_NOTICE = 'patient-email-changed-notice';
    case CRM_FORGOT_PASSWORD = 'crm-forgot-password';
    case CLINIC_FORGOT_PASSWORD = 'clinic-forgot-password';
    case TWO_FACTOR_CODE = 'two-factor-code';

    /** Preselected in the GVL mail dialog by resources/assets/js/app.js. */
    case INFORMATIEF_MET_GVL = 'informatief-met-gvl';
}
