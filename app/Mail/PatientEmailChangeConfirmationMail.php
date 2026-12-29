<?php

namespace App\Mail;

/**
 * Confirmation of a new login address (ticket PatientPortaal 30). Not stored in the CRM mailbox: the link holds the token.
 */
class PatientEmailChangeConfirmationMail extends TwoFactorCodeMail {}
