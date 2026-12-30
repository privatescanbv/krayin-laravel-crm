<?php

namespace Database\Seeders;

use App\Enums\Departments;
use App\Enums\EmailTemplateCode;
use App\Enums\EmailTemplateLanguage;
use App\Enums\EmailTemplateType;
use Illuminate\Database\Seeder;
use Webkul\EmailTemplate\Models\EmailTemplate;

class EmailTemplateSeeder extends Seeder
{
    /**
     * Return all default email templates.
     *
     * Edit subject/content here to change the defaults for a fresh database.
     * In production these can be modified via Instellingen → E-mailsjablonen.
     *
     * Available variables per template are listed in a comment above each entry.
     * See EmailTemplateRenderingService::SUPPORTED_VARIABLES for the full reference.
     */
    public static function templates(): array
    {
        $nl = EmailTemplateLanguage::NEDERLANDS->value;
        $de = EmailTemplateLanguage::DUITS->value;
        $en = EmailTemplateLanguage::ENGELS->value;

        $lead = EmailTemplateType::LEAD->value;
        $algemeen = EmailTemplateType::ALGEMEEN->value;
        $gvl = EmailTemplateType::GVL->value;
        $patient = EmailTemplateType::PATIENT->value;

        $allDepartments = Departments::allValues();

        return [

            // ── Activiteit aangemaakt ─────────────────────────────────────────────
            // Variables: lead.name, lead.title, user.first_name, user.last_name
            [
                'name'        => 'Activiteit aangemaakt',
                'code'        => 'activity-created',
                'type'        => $lead,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Nieuwe activiteit voor {{ lead.name }}',
                'content'     => <<<'HTML'
<p>Beste {{ user.first_name }},</p>
<p>Er is een nieuwe activiteit aangemaakt voor lead <strong>{{ lead.name }}</strong>.</p>
<p>Activiteit: {{ lead.title }}</p>
<p>Met vriendelijke groet,<br>Privatescan CRM</p>
HTML,
            ],

            // ── Activiteit gewijzigd ──────────────────────────────────────────────
            // Variables: lead.name, lead.title, user.first_name, user.last_name
            [
                'name'        => 'Activiteit gewijzigd',
                'code'        => 'activity-modified',
                'type'        => $lead,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Activiteit gewijzigd voor {{ lead.name }}',
                'content'     => <<<'HTML'
<p>Beste {{ user.first_name }},</p>
<p>Een activiteit voor lead <strong>{{ lead.name }}</strong> is gewijzigd.</p>
<p>Activiteit: {{ lead.title }}</p>
<p>Met vriendelijke groet,<br>Privatescan CRM</p>
HTML,
            ],

            // ── Antwoord (NL) ─────────────────────────────────────────────────────
            // Variables: (vrij in te vullen — geen vaste entiteit vereist)
            [
                'name'        => 'Antwoord',
                'code'        => 'reply',
                'type'        => $algemeen,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Re: uw bericht',
                'content'     => <<<'HTML'
<p>Beste,</p>
<p>Hartelijk dank voor uw bericht. Wij nemen zo spoedig mogelijk contact met u op.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Antwoord (DE) ─────────────────────────────────────────────────────
            [
                'name'        => 'Antwort',
                'code'        => 'reply-de',
                'type'        => $algemeen,
                'language'    => $de,
                'departments' => $allDepartments,
                'subject'     => 'Re: Ihre Nachricht',
                'content'     => <<<'HTML'
<p>Sehr geehrte Damen und Herren,</p>
<p>Vielen Dank für Ihre Nachricht. Wir werden uns so bald wie möglich bei Ihnen melden.</p>
<p>Mit freundlichen Grüßen,<br>Privatescan</p>
HTML,
            ],

            // ── Antwoord (EN) ─────────────────────────────────────────────────────
            [
                'name'        => 'Reply',
                'code'        => 'reply-en',
                'type'        => $algemeen,
                'language'    => $en,
                'departments' => $allDepartments,
                'subject'     => 'Re: your message',
                'content'     => <<<'HTML'
<p>Dear,</p>
<p>Thank you for your message. We will get back to you as soon as possible.</p>
<p>Kind regards,<br>Privatescan</p>
HTML,
            ],

            // ── Afspraakbevestiging TB NL ───────────────────────────────────────────────
            // Variables: customer_name, order_reference, order_title, datum_afspraak,
            //            tijd_afspraak, plaats_afspraak, afspraken_tabel
            [
                'name'        => 'Afspraakbevestiging TB plus bloed NL',
                'code'        => 'appointment-tb-blood-email-nl',
                'type'        => EmailTemplateType::ORDER_APPOINTMENT_CONFIRMATION->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Bevestiging afspraak {{ order_number }}',
                'content'     => <<<'HTML'
<<p>Beste {{ customer_name }},</p>
<p>Hierbij bevestigen wij de door u aan Privatescan verstrekte opdracht voor het laten uitvoeren van een Total Bodyscan met aanvullend bloedonderzoek in {{ plaats_afspraak }}.<br>De complete orderbevestiging en de gezondheidsvragenlijst vindt u terug in het pati&euml;ntportaal. Graag ontvangen we zo spoedig mogelijk, bij voorkeur per e-mail, uw akkoord voor de geplande onderzoeken alsmede de door u ingevulde gezondheidsvragenlijst(en).</p>
<p><a title="Inloggen" href="https://patient.dev.privatescan.nl" target="_blank" rel="noopener"><strong>Inloggen pati&euml;ntportaal</strong></a></p>
<p>{{ datum_afspraak }} {{ tijd_afspraak }}</p>
<p>Heeft u vragen? Neem dan gerust contact met ons op.</p>
<p>{{ order_items_table }}</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Informatief met GVL ───────────────────────────────────────────────
            // Variables: person.first_name, person.name, gvl_form_link, gvl_deadline
            [
                'name'        => 'Informatief met GVL',
                'code'        => 'informatief-met-gvl',
                'type'        => $gvl,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Informatie en GVL-formulier voor {{ person.name }}',
                'content'     => <<<'HTML'
<p>Beste {{ person.first_name }},</p>
<p>Bijgaand ontvangt u informatie over uw behandeling.</p>
<p>Om uw behandeling te kunnen verwerken, verzoeken wij u vriendelijk het onderstaande formulier in te vullen vóór <strong>{{ gvl_deadline }}</strong>:</p>
<p><a href="{{ gvl_form_link }}">GVL-formulier invullen</a></p>
<p>Heeft u vragen? Neem dan gerust contact met ons op.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Patiëntportaal notificatie ────────────────────────────────────────
            // Variables: lastname, portal_url, person.first_name, loginUrlWithUsernameHint
            [
                'name'        => 'Patiëntportaal notificatie',
                'code'        => EmailTemplateCode::PATIENT_PORTAL_NOTIFICATION->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Welkom bij het Privatescan patiëntportaal',
                'content'     => <<<'HTML'
    <p>Regel uw zorgzaken nu makkelijk en betrouwbaar online via www.privatescan.nl.</p>
    <p>Beste {{ person.first_name }},</p>
    <p>Privatescan nodigt u van harte uit om uw eigen gezondheidsportaal te openen. Hierin kunt u online zelf:</p>
    <ul>
        <li>uw medisch dossier inzien,</li>
        <li>uitslagen en afspraken inzien,</li>
        <li>vragen stellen,</li>
        <li>wijzigingen in uw gegevens (woonadres, e-mailadres en/of telefoonnummer) doorgeven.</li>
    </ul>
    <p><strong>Hoe opent u een gezondheidsportaal op Privatescan.nl?</strong></p>
    <ol>
        <li>Ga naar <a href="{{ loginUrlWithUsernameHint }}" target="_blank" rel="noopener">{{ $loginUrl }}</a>.</li>
        <li>Klik op de knop <strong>Inloggen</strong> op de hoofdpagina.</li>
        <li>Log in met uw gegevens.</li>
        <li>Logt u voor de eerste keer in? Dan wordt u gevraagd het contract met uw zorgverlener digitaal te ondertekenen.</li>
    </ol>
    <p>De eerste keer stelt u via de link in deze e-mail zelf een wachtwoord in.</p>
    <p>Dankzij deze akkoordverklaring bent u ervan verzekerd dat de uitwisseling van uw gegevens met Privatescan/Herniapoli zorgvuldig en betrouwbaar is geregeld.</p>
    <p><strong>Heeft u vragen?</strong><br>
        U kunt op de ondersteuningspagina veelgestelde vragen en instructievideo’s raadplegen via
        <a href="https://www.privatescan.nl" target="_blank" rel="noopener">www.privatescan.nl</a>.
        Daarnaast kunt u telefonisch contact met ons opnemen.</p>
    <p>Met vriendelijke groet,<br>
        Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: wachtwoord vergeten ───────────────────────────────────────
            // Variables: person.first_name, reset_url
            [
                'name'        => 'Patiënt wachtwoord vergeten',
                'code'        => EmailTemplateCode::PATIENT_FORGOT_PASSWORD->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Wachtwoord resetten voor uw patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ person.first_name }},</p>
<p>U heeft een verzoek ingediend om uw wachtwoord voor het Privatescan patiëntportaal te resetten.</p>
<p>Klik op de onderstaande link om een nieuw wachtwoord in te stellen:</p>
<p><a href="{{ reset_url }}">Wachtwoord resetten</a></p>
<p>Deze link is <strong>{{ link_valid_hours }} uur</strong> geldig. Heeft u geen verzoek ingediend? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Patiënt: uitnodiging voor een machtiging ───────────────────────────
            // Variables: recipient_name, holder_name, accept_url, link_valid_days
            [
                'name'        => 'Patiënt uitnodiging machtiging',
                'code'        => EmailTemplateCode::PATIENT_MANDATE_INVITATION->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Uitnodiging voor het patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} nodigt u uit om mee te kijken in het patiëntportaal.</p>
<p><a href="{{ accept_url }}">Bekijk de uitnodiging</a></p>
<p>U logt in met uw eigen account en kiest daarna of u de uitnodiging accepteert. De link is <strong>{{ link_valid_days }} dagen</strong> geldig en alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: uitnodiging voor een machtiging, ontvanger zonder account ─
            // Variables: recipient_name, holder_name, activation_url, accept_url, link_valid_days
            [
                'name'        => 'Patiënt uitnodiging machtiging met nieuw account',
                'code'        => EmailTemplateCode::PATIENT_MANDATE_INVITATION_NEW_ACCOUNT->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Uitnodiging voor het patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} nodigt u uit om mee te kijken in het patiëntportaal. Daarvoor hebben we een account voor u aangemaakt.</p>
<p>1. <a href="{{ activation_url }}">Activeer uw account</a> en kies een wachtwoord.</p>
<p>2. <a href="{{ accept_url }}">Bekijk de uitnodiging</a> en kies of u die accepteert.</p>
<p>U ziet pas iets als u de uitnodiging accepteert. De uitnodiging is <strong>{{ link_valid_days }} dagen</strong> geldig en alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: herinnering aan een actieve machtiging (neutraal) ─────────
            // Variables: holder_name, recipient_name, since, portal_url. Bewust zonder dossier, product, doel of document.
            [
                'name'        => 'Patiënt herinnering machtiging',
                'code'        => EmailTemplateCode::PATIENT_MANDATE_REMINDER->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Herinnering: wie kan meekijken in uw patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ holder_name }},</p>
<p>{{ recipient_name }} kan sinds {{ since }} met uw machtiging meekijken in het patiëntportaal.</p>
<p>Is dat nog steeds de bedoeling? Dan hoeft u niets te doen. Wilt u dat niet meer? <a href="{{ portal_url }}">Trek de machtiging in</a>.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: documenten gedeeld met een zelfgekozen ontvanger ──────────
            // Variables: recipient_name, holder_name, open_url, valid_until. Bewust zonder titel, type, aantal of medische tekst.
            [
                'name'        => 'Patiënt documenten gedeeld',
                'code'        => EmailTemplateCode::PATIENT_SHARE_INVITATION->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Er is iets met u gedeeld via het patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ recipient_name }},</p>
<p>{{ holder_name }} heeft via het patiëntportaal iets met u gedeeld.</p>
<p><a href="{{ open_url }}">Bekijk wat er met u is gedeeld</a></p>
<p>Na het openen van de link ontvangt u een code op dit e-mailadres. De link werkt tot en met {{ valid_until }} en is alleen voor u bedoeld. Kent u de afzender niet? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: nieuw loginadres bevestigen (naar het nieuwe adres) ───────
            // Variables: person_name, verify_url, link_valid_hours
            [
                'name'        => 'Patiënt e-mailadres bevestigen',
                'code'        => EmailTemplateCode::PATIENT_EMAIL_CHANGE_CONFIRMATION->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Bevestig uw nieuwe e-mailadres voor het patiëntportaal',
                'content'     => <<<'HTML'
<p>Beste {{ person_name }},</p>
<p>U wilt dit e-mailadres gebruiken om in te loggen op het patiëntportaal.</p>
<p><a href="{{ verify_url }}">Bevestig uw nieuwe e-mailadres</a></p>
<p>De link is <strong>{{ link_valid_hours }} uur</strong> geldig. Tot u bevestigt, logt u in met uw huidige e-mailadres. Hebt u dit niet zelf gevraagd? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── Patiënt: loginadres gewijzigd (neutraal, naar het oude adres) ──────
            // Variables: person_name. Bewust zonder nieuw adres en zonder link.
            [
                'name'        => 'Patiënt e-mailadres gewijzigd',
                'code'        => EmailTemplateCode::PATIENT_EMAIL_CHANGED_NOTICE->value,
                'type'        => $patient,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Uw e-mailadres voor het patiëntportaal is gewijzigd',
                'content'     => <<<'HTML'
<p>Beste {{ person_name }},</p>
<p>Het e-mailadres waarmee u inlogt op het patiëntportaal is gewijzigd. U logt voortaan in met het nieuwe adres; dit adres gebruiken we daarvoor niet meer.</p>
<p>Hebt u dit niet zelf gedaan? Neem dan direct contact met ons op.</p>
<p>Met vriendelijke groet,<br>Privatescan / Herniapoli</p>
HTML,
            ],

            // ── CRM-medewerker: wachtwoord vergeten ────────────────────────────────
            // Variables: user.first_name, reset_url
            [
                'name'        => 'CRM wachtwoord vergeten',
                'code'        => EmailTemplateCode::CRM_FORGOT_PASSWORD->value,
                'type'        => $algemeen,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Wachtwoord resetten voor uw CRM account',
                'content'     => <<<'HTML'
<p>Beste {{ user.first_name }},</p>
<p>U heeft een verzoek ingediend om uw wachtwoord voor het Privatescan CRM te resetten.</p>
<p>Klik op de onderstaande link om een nieuw wachtwoord in te stellen:</p>
<p><a href="{{ reset_url }}">Wachtwoord resetten</a></p>
<p>Deze link is <strong>1 uur</strong> geldig. Heeft u geen verzoek ingediend? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Kliniekportaal: wachtwoord vergeten ───────────────────────────────
            // Variables: user.first_name, reset_url
            [
                'name'        => 'Kliniekportaal wachtwoord vergeten',
                'code'        => EmailTemplateCode::CLINIC_FORGOT_PASSWORD->value,
                'type'        => $algemeen,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Wachtwoord resetten voor het kliniekportaal',
                'content'     => <<<'HTML'
<p>Beste {{ user.first_name }},</p>
<p>U heeft een verzoek ingediend om uw wachtwoord voor het Privatescan kliniekportaal te resetten.</p>
<p>Klik op de onderstaande link om een nieuw wachtwoord in te stellen:</p>
<p><a href="{{ reset_url }}">Wachtwoord resetten</a></p>
<p>Deze link is <strong>{{ link_valid_hours }} uur</strong> geldig. Heeft u geen verzoek ingediend? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── 2FA verificatiecode (patiënt, kliniek, medewerker) ─────────────────
            // Variables: code
            [
                'name'        => '2FA verificatiecode',
                'code'        => EmailTemplateCode::TWO_FACTOR_CODE->value,
                'type'        => $algemeen,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Uw verificatiecode',
                'content'     => <<<'HTML'
<p>Beste,</p>
<p>Uw verificatiecode om in te loggen is:</p>
<p style="font-size: 24px; font-weight: bold; letter-spacing: 4px;">{{ code }}</p>
<p>Deze code is <strong>10 minuten</strong> geldig. Heeft u niet geprobeerd in te loggen? Dan kunt u deze e-mail negeren.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Medewerker aanmaken ────────────────────────────────────────────────
            // Variables: user.first_name, user.last_name, user.email
            [
                'name'        => 'Medewerker aanmaken',
                'code'        => EmailTemplateCode::CREATE_USER->value,
                'type'        => $algemeen,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Welkom bij Privatescan CRM',
                'content'     => <<<'HTML'
<p>Beste {{ user.first_name }},</p>
<p>Uw account voor het Privatescan CRM is aangemaakt.</p>
<p>U kunt inloggen met het volgende e-mailadres: <strong>{{ user.email }}</strong></p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Order mail (legacy — geen code, wordt ook via OrderMailService aangemaakt) ──
            // Variables: customer_name, order_reference, order_title,
            //            appointments_by_person, form_link_section, approval_instructions,
            //            company_signature
            [
                'name'        => 'Order mail',
                'code'        => null,
                'type'        => EmailTemplateType::ORDER_APPOINTMENT_CONFIRMATION->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Order {{ order_reference }} | {{ order_title }}',
                'content'     => <<<'HTML'
<p>Beste {{ customer_name }},</p>
<p>Hierbij bevestigen wij uw afspraak(en) voor order {{ order_reference }} ({{ order_title }}).</p>
{{ appointments_by_person }}
{{ form_link_section }}
<p>{{ approval_instructions }}</p>
<p>Met vriendelijke groet,<br>{{ company_signature }}</p>
HTML,
            ],

            // ── Behandelovereenkomst ───────────────────────────────────────────────
            // Variables: customer_name, order_reference, order_title, datum_afspraak,
            //            tijd_afspraak, plaats_afspraak, afspraken_tabel
            [
                'name'        => 'Behandelovereenkomst',
                'code'        => 'treatment-agreement',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Uw behandelingsovereenkomst {{ order_reference }}',
                'content'     => <<<'HTML'
<p>Beste {{ customer_name }},</p>
<p>Hierbij bevestigen wij uw afspraak voor order <strong>{{ order_reference }}</strong> ({{ order_title }}).</p>
{{ afspraken_tabel }}
<p>Heeft u vragen? Neem dan gerust contact met ons op.</p>
<p>Met vriendelijke groet,<br>Privatescan</p>
HTML,
            ],

            // ── Behandelovereenkomst Hals─────────────────────────────────────────
            // Variables: customer_name, order_reference, order_title, datum_afspraak,
            //            tijd_afspraak, plaats_afspraak, afspraken_tabel
            [
                'name'        => 'Behandelingsovereenkomst Halswervelkolom',
                'code'        => 'treatment-agreement-cervical_spine',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Behandelingsovereenkomst | Halswervelkolom',
                'content'     => <<<'HTML'
<p>Geachte {{ customer_name }},</p>
<p>Zoals telefonisch besproken, stuur ik u via deze e-mail de behandelingsovereenkomst inclusief praktische informatie met betrekking tot uw aankomende [type operatie] bij Procelsio Clinic in Essen.</p>
<ol>
<li>Behandelingsovereenkomst:<br>In de bijlage van deze e-mail vindt u de behandelingsovereenkomst tussen u, Dr. Jost Thissen en de Procelsio Clinic voor uw geplande minimaal invasieve [type operatie] op [Datum-operatie]. Wij verzoeken u vriendelijk om deze overeenkomst zorgvuldig door te lezen en te ondertekenen. U kunt de ondertekende overeenkomst retourneren via e-mail. Graag ontvang ik de ondertekende overeenkomst voor [zelf kunnen invullen] retour. Daarnaast vindt u in de bijlagen:<br>
<ul>
<li>Een nazorg brochure over het herstelproces na de operatie;</li>
<li>De algemene voorwaarden van de behandeling;</li>
<li>Een informatiefolder met praktische informatie ter voorbereiding op de operatie;</li>
<li>Een informatieformulier over de anesthesie (narcose);</li>
<li>Informatie met betrekking tot het hotel waar wij mee samenwerken</li>
</ul>
</li>
<li>Machtiging aanvraag zorgverzekeraar:<br>Zodra wij uw ondertekende behandelingsovereenkomst ontvangen, zullen wij u voorzien van een Arztbrief en een Kostenvoranschlag (kostenraming). Houd er rekening mee dat bij een zakelijke betaling u geen aanspraak kunt maken op uw zorgverzekeraar. Nadere informatie en de benodigde documenten ontvangt u van ons na ontvangst van uw ondertekende behandelingsovereenkomst. De zorgverzekeraar geeft de voorkeur aan een verwijzing van een medische specialist (huisarts bijvoorbeeld) die gericht is aan Procelsio Clinic te Essen, waarbij de operatieve ingreep wordt uitgevoerd door Dr. Jost Thissen. Let op: Geen Herniapoli of Privatescan benoemen in de verwijzing.</li>
<li>Intake, operatie &amp; ontslag:&nbsp;<br>Op {{ datum_afspraak }} staat uw intakebespreking gepland met Dr. Jost Thissen en de anesthesist in de Procelsio Clinic Essen. Tijdens deze bespreking zal ook een Nederlandse begeleider vanuit Herniapoli aanwezig zijn om u te ondersteunen en te vertalen. U ontvangt het exacte tijdstip &eacute;&eacute;n werkdag voor de intakebespreking. Deze intakebespreking zal waarschijnlijk in de middag plaatsvinden. De verwachte ontslagdatum staat vermeld in de behandelingsovereenkomst.</li>
<li>Facturering &amp; operatieverslag:&nbsp;<br>De kosten van de operatie zoals vermeld in de behandelingsovereenkomst dienen te worden voldaan uiterlijk op de maandag v&oacute;&oacute;r de ingreep. Na de operatie ontvangt u van ons een factuur waarin aangegeven is dat u de kosten heeft voldaan. Ongeveer een week na de operatie ontvangt u het operatieverslag in het Duits van ons per e-mail.</li>
<li>Narcoseformulier:<br>Voor uw behandeling onder algehele narcose hebben wij voorafgaand aan uw operatie een ingevulde gezondheidsvragenlijst van u nodig. Gelieve het bijgevoegde informatieformulier over anesthesie zorgvuldig door te lezen. Dit formulier wordt tevens ook nog uitgebreid besproken samen met de Anesthesist tijdens het intakegesprek voorafgaand aan uw behandeling. Wij verzoeken u vriendelijk de onderstaande gezondheidsverklaring uiterlijk [datum-zelf-invullen] volledig en naar waarheid in te vullen.
<p>Klik op de volgende link om de gezondheidsvragenlijst in te vullen: <a href="https://newcrm.dev.privatescan.nl/{{ gvl_form_link }}">Naar de gezondheidsverklaring &gt;&nbsp;</a></p>
</li>
</ol>
<p>Mocht u nog vragen hebben of verdere ondersteuning nodig hebben, aarzel dan niet om contact op te nemen met ons team. We staan klaar om uw vragen te beantwoorden en u bij te staan gedurende uw behandeling.</p>
<p>Met vriendelijke groet,<br>{{ company_signature }}</p>
HTML,
            ],
            [
                'name'        => 'Orderbevestiging TB zonder bloed NL',
                'code'        => 'order-ackn-TB-no-blood',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Orderbevestiging TB zonder bloed NL',
                'content'     => <<<'HTML'
<p>{{ order_aanhef }}<br>{{ address_full }}</p>
<p>&nbsp;</p>
<p style="text-align: right;">Hengelo, {{ current_date }}</p>
<p style="text-align: left;">&nbsp;</p>
<p style="text-align: left;">Onze referentie: {{ order_reference }}</p>
<p style="text-align: left;">Geachte {{ customer_name}},</p>
<p style="text-align: left;">Hierbij bevestigen wij de door u aan Privatescan verstrekte opdracht voor het laten uitvoeren van een Total Bodyscan zonder aanvullend bloedonderzoek.</p>
<p style="text-align: left;"><strong>Afspraakgegevens:</strong><br>Uw afspraak is tot stand gekomen in overleg met {{ adviseur }} en staat ingepland voor {{ datum_afspraak }} om {{ tijd_afspraak }} uur in &nbsp;{{ plaats_afspraak }}. {{ meldplek }}</p>
<p style="text-align: left;">De volgende onderzoeken worden uitgevoerd:<br>{{ order_summary_table }}</p>
<p>Voor een optimaal verloop en een goede voorbereiding op de onderzoeken verzoeken wij u om de meegestuurde informatie zorgvuldig door te lezen.</p>
<p>Graag ontvangen we zo spoedig mogelijk, bij voorkeur per e-mail, uw akkoord voor de geplande onderzoeken alsmede de door u ingevulde gezondheidsvragenlijst(en). Het totaalbedrag van {{ order_total }} dient v&oacute;&oacute;r de onderzoeksdatum op onze bank te zijn bijgeschreven op ons IBAN rekeningnummer, NL11 INGB 0673 2299 71 &nbsp;o.v.v. onze referentie: {{ order_reference }}. U ontvangt separaat de factuur.</p>
<p>Met dank voor uw opdracht wens ik u alvast een aangenaam verblijf in de kliniek.</p>
<p>Met vriendelijke groet,</p>
<table style="border-collapse: collapse; width: 100%; border-width: 0px; border-spacing: 0px;" border="1"><colgroup><col style="width: 50%;"><col style="width: 50%;"></colgroup>
<tbody>
<tr>
<td style="border-width: 0px; padding: 0px;">{{ adviseur }}<br>Binnendienst adviseur</td>
<td style="border-width: 0px; padding: 0px;">voor akkoord:<br>{{ customer_name }}</td>
</tr>
</tbody>
</table>
<!-- pagebreak -->
<p><strong>Rapportage, vertaling en begeleiding</strong><br>Na afloop van de onderzoeken (MRI en/of CT) krijgt u een CD/DVD en/of QR-code mee van de gemaakte beelden. Van de resultaten ontvangt u een schriftelijk Duits verslag. Een vertaling van het verslag maakt geen onderdeel uit van het onderzoeksprogramma. Uit ervaring is gebleken dat de meerderheid van onze cli&euml;nten geen behoefte heeft aan een vertaling indien er bij de onderzoeken geen bijzonderheden zijn aangetroffen. Een vertaling van het verslag (volledig of samenvatting) kunt u bestellen bij de begeleiding in de kliniek of achteraf bij Privatescan. Namens Privatescan is op de onderzoeksdag Nederlandstalige begeleiding aanwezig.</p>
<p><strong>Aankomst kliniek</strong><br>Ten behoeve van uw onderzoeken heeft Privatescan tijd op apparatuur (MRI, CT etc.) en bij artsen gereserveerd. Om te voorkomen dat er op uw onderzoeksdag (te) lange vertragingen en wachttijden ontstaan, is het van belang dat u uiterlijk op de overeengekomen tijd aanwezig bent in de kliniek. Houdt daarom rekening met mogelijke files op uw route. Bij vertraging van meer dan 30 minuten, bestaat de mogelijkheid dat uw onderzoek dient te worden verplaatst om verder oplopende wachttijden voor de mensen die na u staan ingepland te voorkomen. Wij vragen u dan ook vriendelijk om bij vertraging direct contact met ons op te nemen. Vanaf &rsquo;s morgens 8:30 uur zijn we hiervoor bereikbaar via 074 &ndash; 255 2 680.</p>
HTML,
            ],
            [
                'name'        => 'Orderbevestiging TB aanvullend bloed NL',
                'code'        => 'order-ackn-TB-blood',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Orderbevestiging TB aanvullend bloed NL',
                'content'     => <<<'HTML'
<p>{{ order_aanhef }}<br>{{ address_full }}</p>
<p>&nbsp;</p>
<p style="text-align: right;">Hengelo, {{ current_date }}</p>
<p style="text-align: left;">&nbsp;</p>
<p style="text-align: left;">Onze referentie: {{ order_reference }}</p>
<p style="text-align: left;">Geachte {{ customer_name}},</p>
<p style="text-align: left;">Hierbij bevestigen wij de door u aan Privatescan verstrekte opdracht voor het laten uitvoeren van een Total Bodyscan met aanvullend bloedonderzoek.</p>
<p style="text-align: left;"><strong>Afspraakgegevens:</strong><br>Uw afspraak is tot stand gekomen in overleg met {{ adviseur }} en staat ingepland voor {{ datum_afspraak }} om {{ tijd_afspraak }} uur in &nbsp;{{ plaats_afspraak }}. {{ meldplek }}</p>
<p style="text-align: left;">De volgende onderzoeken worden uitgevoerd:<br>{{ order_summary_table }}</p>
<p>Voor een optimaal verloop en een goede voorbereiding op de onderzoeken verzoeken wij u om de meegestuurde informatie zorgvuldig door te lezen.</p>
<p>Graag ontvangen we zo spoedig mogelijk, bij voorkeur per e-mail, uw akkoord voor de geplande onderzoeken alsmede de door u ingevulde gezondheidsvragenlijst(en). Het totaalbedrag van {{ order_total }} dient v&oacute;&oacute;r de onderzoeksdatum op onze bank te zijn bijgeschreven op ons IBAN rekeningnummer, NL11 INGB 0673 2299 71 &nbsp;o.v.v. onze referentie: {{ order_reference }}. U ontvangt separaat de factuur.</p>
<p>Met dank voor uw opdracht wens ik u alvast een aangenaam verblijf in de kliniek.</p>
<p>Met vriendelijke groet,</p>
<table style="border-collapse: collapse; width: 100%; border-width: 0px; border-spacing: 0px;" border="1"><colgroup><col style="width: 47.3948%;"><col style="width: 52.6052%;"></colgroup>
<tbody>
<tr>
<td style="padding: 0px; border-width: 0px;">{{ adviseur }}<br>Binnendienst adviseur</td>
<td style="padding: 0px; border-width: 0px;">voor akkoord:<br>{{ customer_name }}</td>
</tr>
</tbody>
</table>
<!-- pagebreak -->
<p><strong>Rapportage, vertaling en begeleiding</strong><br>Na afloop van de onderzoeken (MRI en/of CT) krijgt u een CD/DVD en/of QR-code mee van de gemaakte beelden. Van de resultaten ontvangt u een schriftelijk Duits verslag. Een vertaling van het verslag maakt geen onderdeel uit van het onderzoeksprogramma. Uit ervaring is gebleken dat de meerderheid van onze cli&euml;nten geen behoefte heeft aan een vertaling indien er bij de onderzoeken geen bijzonderheden zijn aangetroffen. Een vertaling van het verslag (volledig of samenvatting) kunt u bestellen bij de begeleiding in de kliniek of achteraf bij Privatescan. Namens Privatescan is op de onderzoeksdag Nederlandstalige begeleiding aanwezig.</p>
<p><strong>Aankomst kliniek</strong><br>Ten behoeve van uw onderzoeken heeft Privatescan tijd op apparatuur (MRI, CT etc.) en bij artsen gereserveerd. Om te voorkomen dat er op uw onderzoeksdag (te) lange vertragingen en wachttijden ontstaan, is het van belang dat u uiterlijk op de overeengekomen tijd aanwezig bent in de kliniek. Houdt daarom rekening met mogelijke files op uw route. Bij vertraging van meer dan 30 minuten, bestaat de mogelijkheid dat uw onderzoek dient te worden verplaatst om verder oplopende wachttijden voor de mensen die na u staan ingepland te voorkomen. Wij vragen u dan ook vriendelijk om bij vertraging direct contact met ons op te nemen. Vanaf &rsquo;s morgens 8:30 uur zijn we hiervoor bereikbaar via 074 &ndash; 255 2 680.</p>
HTML,
            ],
            [
                'name'        => 'Orderbevestiging TB zonder bloed ENG',
                'code'        => 'order-ackn-TB-no-blood-ENG',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $en,
                'departments' => $allDepartments,
                'subject'     => 'Orderbevestiging TB zonder bloed ENG',
                'content'     => <<<'HTML'
<p>{{ order_aanhef }}<br>{{ address_full }}</p>
<p>&nbsp;</p>
<p style="text-align: right;">Hengelo, {{ current_date }}</p>
<p style="text-align: left;">&nbsp;</p>
<p style="text-align: left;">Our reference: {{ order_reference }}</p>
<p style="text-align: left;">Dear {{ customer_name}},</p>
<p style="text-align: left;">We hereby confirm your order to have a Total Body Scan done.</p>
<p style="text-align: left;"><strong>Details of the appointment:</strong><br>Your appointment has been discussed with {{ adviseur }} and will take place on {{ datum_afspraak }} at {{ tijd_afspraak }} } o'clock at the {{ plaats_afspraak }}. You may report to the reception at the main entrance. {{ meldplek }}</p>
<p>The following medical check-ups will be conducted:<br>{{ order_summary_table }}</p>
<p>For an optimal preparation for the examinations it is very important that you read the included information carefully.</p>
<p>After filling in the health questionnaire please return it to us, as well as a confirmation of your booking by email. The total amount of {{ order_total }} has to be paid upfront by bank into our IBAN account number, NL11 INGB 0673 2299 71 stating our reference number: {{ order_reference }}. You will receive the invoice separately.</p>
<p>We thank you for your order and wish you a pleasant stay at the clinic.</p>
<p>Yours sincerely,</p>
<table style="border-collapse: collapse; width: 100%; border-width: 0px;" border="1"><colgroup><col style="width: 50%;"><col style="width: 50%;"></colgroup>
<tbody>
<tr>
<td style="border-width: 0px;">{{ adviseur }}<br>Internal advisor</td>
<td style="border-width: 0px;">for consent:<br>{{ customer_name }}</td>
</tr>
<tr>
<td style="border-width: 0px;">&nbsp;</td>
<td style="border-width: 0px;">&nbsp;</td>
</tr>
</tbody>
</table>
<p><!-- pagebreak --></p>
<p><strong>Written report, translation and English speaking attendant</strong><br>At the end of the examinations (MRI and/or CT) you will receive a CD/DVD and/or QR-code with all the images of the scan. You will receive a written report (in German). A translation to Dutch or English is not part of the examination package. Experience has shown that the majority of our clients do not need a translation if no specific abnormalities were found during the examinations. A translation of the report (complete or summary) can be ordered at the attendant in the clinic or afterwards at Privatescan. On behalf of Privatescan a Dutch / English speaking attendant is available on the day of the examination.</p>
<p><strong>Arrival at the clinic</strong><br>For the examinations, Privatescan has reserved time on the equipment (MRI, CT etc.) and with doctors. To prevent long delays and waiting time on your examination day, it is important to be present in the clinic no later than the agreed arrival time. Take possible traffic jams on your route into account. In the event of a delay of more than 30 minutes, there is a possibility that your examination needs to be changed to a different date in order to prevent further waiting time for the people scheduled after you. We kindly ask you to contact us directly in case of possible delay. From 8:30 a.m. we can be reached via 074 - 255 2 680.</p>
HTML,
            ],
            [
                'name'        => 'Orderbevestiging los onderzoek NL',
                'code'        => 'order-ackn-los-onderzoek',
                'type'        => EmailTemplateType::ORDER_ACKNOWLEDGEMENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Orderbevestiging los onderzoek NL',
                'content'     => <<<'HTML'
<p>&nbsp;</p>
<p style="text-align: right;">Hengelo, {{ current_date }}</p>
<p style="text-align: left;">&nbsp;</p>
<p style="text-align: left;">Onze referentie: {{ order_reference }}</p>
<p style="text-align: left;">Geachte {{ customer_name}},</p>
<p style="text-align: left;">Hierbij bevestigen wij de door u aan Privatescan verstrekte opdracht voor het laten uitvoeren van een medisch onderzoek.</p>
<p style="text-align: left;"><strong>Afspraakgegevens:</strong><br>Uw afspraak is tot stand gekomen in overleg met {{ adviseur }} en staat ingepland voor {{ datum_afspraak }} om {{ tijd_afspraak }} uur in {{ plaats_afspraak }}. {{ meldplek }}</p>
<p style="text-align: left;">De volgende onderzoeken worden uitgevoerd:<br>{{ order_summary_table }}</p>
<p>Voor een optimaal verloop en een goede voorbereiding op de onderzoeken verzoeken wij u om de meegestuurde informatie zorgvuldig door te lezen.</p>
<p>Graag ontvangen we zo spoedig mogelijk, bij voorkeur per e-mail, uw akkoord voor de geplande onderzoeken alsmede de door u ingevulde gezondheidsvragenlijst(en). Het totaalbedrag van {{ order_total }} dient v&oacute;&oacute;r de onderzoeksdatum op onze bank te zijn bijgeschreven op ons IBAN rekeningnummer, NL11 INGB 0673 2299 71 &nbsp;o.v.v. onze referentie: {{ order_reference }}. U ontvangt separaat de factuur.</p>
<p>Met dank voor uw opdracht wens ik u alvast een aangenaam verblijf in de kliniek.</p>
<p>Met vriendelijke groet,</p>
<p>&nbsp;</p>
<table style="border-collapse: collapse; width: 100%; border-width: 0px; border-spacing: 0px;" border="1"><colgroup><col style="width: 50%;"><col style="width: 50%;"></colgroup>
<tbody>
<tr>
<td style="border-width: 0px; padding: 0px;">{{ adviseur }}<br>Binnendienst adviseur</td>
<td style="border-width: 0px; padding: 0px;">voor akkoord:<br>{{ customer_name }}</td>
</tr>
</tbody>
</table>
<!-- pagebreak -->
<p><strong>Rapportage, vertaling en begeleiding</strong><br>Na afloop van de onderzoeken (MRI en/of CT) krijgt u een CD/DVD en/of QR-code mee van de gemaakte beelden. Van de resultaten ontvangt u een schriftelijk Duits verslag. Een vertaling van het verslag maakt geen onderdeel uit van het onderzoeksprogramma. Uit ervaring is gebleken dat de meerderheid van onze cli&euml;nten geen behoefte heeft aan een vertaling indien er bij de onderzoeken geen bijzonderheden zijn aangetroffen. Een vertaling van het verslag (volledig of samenvatting) kunt u bestellen bij de begeleiding in de kliniek of achteraf bij Privatescan. Namens Privatescan is op de onderzoeksdag Nederlandstalige begeleiding aanwezig.</p>
<p><strong>Aankomst kliniek</strong><br>Ten behoeve van uw onderzoeken heeft Privatescan tijd op apparatuur (MRI, CT etc.) en bij artsen gereserveerd. Om te voorkomen dat er op uw onderzoeksdag (te) lange vertragingen en wachttijden ontstaan, is het van belang dat u uiterlijk op de overeengekomen tijd aanwezig bent in de kliniek. Houdt daarom rekening met mogelijke files op uw route. Bij vertraging van meer dan 30 minuten, bestaat de mogelijkheid dat uw onderzoek dient te worden verplaatst om verder oplopende wachttijden voor de mensen die na u staan ingepland te voorkomen. Wij vragen u dan ook vriendelijk om bij vertraging direct contact met ons op te nemen. Vanaf &rsquo;s morgens 8:30 uur zijn we hiervoor bereikbaar via 074 &ndash; 255 2 680.</p>
HTML,
            ],
            [
                'name'        => 'Afspraak bevestiging Evidia',
                'code'        => 'acknowledge-order-mail-evidia',
                'type'        => EmailTemplateType::ORDER_APPOINTMENT_CONFIRMATION->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Order {{ order_reference }} | {{ order_title }}',
                'content'     => <<<'HTML'
<p>Beste {{ customer_name }},</p>
<p>Hierbij bevestig ik de afspraak voor het laten uitvoeren van medische onderzoeken op {{ datum_afspraak }} om {{ tijd_afspraak }} uur in &nbsp;Bochum.</p>
<p>Graag ontvangen wij uiterlijk {{ datum_bevestiging }} voor 12.00 uur een definitieve bevestiging van u, zodat ik uw schriftelijke akkoord heb en de afspraak definitief kan bevestigen bij de kliniek.</p>
<p>In uw eigen pati&euml;ntportaal treft u de orderbevestiging, een in te vullen vragenlijst, onderzoekkaart(en) waarin u kunt lezen hoe een onderzoek als deze zal verlopen en wat u ervan mag verwachten en fiscale informatie. Via onderstaande link gaat u naar de inlogpagina van het portaal.</p>
<p><a title="Inloggen" href="https://patient.dev.privatescan.nl" target="_blank" rel="noopener"><strong>Inloggen pati&euml;ntportaal</strong></a></p>
<p>Graag ontvangen wij uiterlijk {{ order_gvl_deadline }} voor 12.00 uur de bijgevoegde vragenlijst ingevuld retour.</p>
<p>Parkeren kunt u op het parkeerdek van P1 of P2 van het Augusta Krankenhaus (Bergstra&szlig;e 26, 44791 te Bochum), tegenover het Gesundheitszentrum (Evidia, aan de Bergstra&szlig;e 25, 44791 te Bochum). Het parkeerdek van P1 is met het gezondheidscentrum verbonden met een loopbrug. Via deze loopbrug kunt u zich bij Evidia op de 4e etage melden.</p>
<p>Voor na de onderzoeken dient u zelf wat te eten mee te nemen. Wij zorgen wel voor koffie/thee.<br>U dient nuchter te zijn vanaf 7.00 uur die ochtend. Voor dit tijdstip adviseer ik u om wel wat te eten. In de tussentijd mag u wel water drinken, maar geen cafe&iuml;nehoudende dranken en/of etenswaren nuttigen.</p>
<p>Houd rekening met mogelijke verkeersdrukte en vertrek op tijd.</p>
<p>Als u nog vragen heeft kunt u ons altijd even bellen op nummer 074 - 255 26 80.</p>
<p>Wij vernemen graag uw akkoord voor dit onderzoek en wensen u alvast veel succes op uw onderzoeksdag.</p>
<p>Met vriendelijke groet,<br>{{ company_signature }}</p>
HTML,
            ],
            [
                'name'        => 'Afspraak bevestiging Augusta',
                'code'        => 'acknowledge-order-mail-augusta',
                'type'        => EmailTemplateType::ORDER_APPOINTMENT_CONFIRMATION->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Order {{ order_reference }} | {{ order_title }}',
                'content'     => <<<'HTML'
<p>Beste {{ customer_name }},</p>
<p>Hierbij bevestig ik de afspraak voor het laten uitvoeren van medische onderzoeken op {{ datum_afspraak }} om {{ tijd_afspraak }} uur in &nbsp;Bochum.</p>
<p>Graag ontvangen wij uiterlijk {{ order_bevesting_datum_plus_1_dag }} voor 12.00 uur een definitieve bevestiging van u, zodat ik uw schriftelijke akkoord heb en de afspraak definitief kan bevestigen bij de kliniek.</p>
<p>In uw eigen pati&euml;ntportaal treft u de orderbevestiging, een in te vullen vragenlijst, onderzoekkaart(en) waarin u kunt lezen hoe een onderzoek als deze zal verlopen en wat u ervan mag verwachten en fiscale informatie. Via onderstaande link gaat u naar de inlogpagina van het portaal.</p>
<p><a title="Inloggen" href="https://patient.dev.privatescan.nl" target="_blank" rel="noopener"><strong>Inloggen pati&euml;ntportaal</strong></a></p>
<p>Graag ontvangen wij uiterlijk {{ order_gvl_deadline }} voor 12.00 uur de bijgevoegde vragenlijst ingevuld retour.</p>
<p>De afspraak vindt plaats bij de Ambulante Kardiologie Augusta Klinik aan de Bergstrasse 26, 44791 te Bochum.<br>Wanneer u in de parkeergarage (P1 of P2 &ndash; hiervoor krijgt u een uitrijkaartje) bent aangekomen dient u contact op te nemen met de begeleid(st)er. Dit mag op nummer +316 34 159 513. Hij/zij zal u dan ophalen.</p>
<p>Voor na de onderzoeken dient u zelf wat te eten mee te nemen. Wij zorgen wel voor koffie/thee.<br>U dient nuchter te zijn vanaf 7.00 uur die ochtend. Voor dit tijdstip adviseer ik u om wel wat te eten. In de tussentijd mag u wel water drinken, maar geen cafe&iuml;nehoudende dranken en/of etenswaren nuttigen.</p>
<p>Houd rekening met mogelijke verkeersdrukte en vertrek op tijd.</p>
<p>Als u nog vragen heeft kunt u ons altijd even bellen op nummer 074 - 255 26 80.</p>
<p>Wij vernemen graag uw akkoord voor dit onderzoek en wensen u alvast veel succes op uw onderzoeksdag.</p>
<p>Met vriendelijke groet,<br>{{ company_signature }}</p>
HTML,
            ],
            [
                'name'        => 'Patient notificatie er staat nieuwe content klaar',
                'code'        => EmailTemplateCode::PATIENT_PORTAL_NOTIFICATION_NEW_CONTENT,
                'type'        => EmailTemplateType::PATIENT->value,
                'language'    => $nl,
                'departments' => $allDepartments,
                'subject'     => 'Nieuw bericht beschikbaar in uw patiëntenportaal',
                'content'     => <<<'HTML'
<p>Beste {{ customer_name }},</p>
<p>Er staan nieuwe documenten, formulieren of verzoeken voor je klaar in jouw patiëntportaal.</p>
<p>Klik hier om deze te bekijken:<br>
{portal_link}</p>
<p>Met vriendelijke groet,
<br>{{ company_signature }}
</p>
HTML,
            ],
        ];
    }

    /**
     * Seed email templates.
     *
     * Uses firstOrCreate keyed on `code` (or `name` for the legacy order-mail template)
     * so this seeder is safe to re-run — existing records (incl. admin edits) are never
     * overwritten.
     */
    public function run(): void
    {
        foreach (self::templates() as $template) {
            $key = isset($template['code'])
                ? ['code' => $template['code']]
                : ['name' => $template['name']];

            EmailTemplate::firstOrCreate($key, $template);
        }
    }
}
