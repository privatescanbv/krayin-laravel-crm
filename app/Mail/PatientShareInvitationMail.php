<?php

namespace App\Mail;

/**
 * Invitation to open a share. Not stored in the CRM mailbox: the link holds the token.
 */
class PatientShareInvitationMail extends TwoFactorCodeMail {}
