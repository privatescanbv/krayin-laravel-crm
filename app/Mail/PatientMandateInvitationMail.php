<?php

namespace App\Mail;

/**
 * Invitation for a mandate. Not stored in the CRM mailbox: the link holds the token.
 */
class PatientMandateInvitationMail extends TwoFactorCodeMail {}
