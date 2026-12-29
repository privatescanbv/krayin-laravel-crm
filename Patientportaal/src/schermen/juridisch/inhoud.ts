/**
 * Juridische teksten patiëntportaal (AVG / WGBO / ePrivacy).
 * Versie 2026.1 — 12-12-2026.
 */

export const JURIDISCH_VERSIE = '2026.1'
export const JURIDISCH_DATUM = '12-12-2026'

export type JuridischBlok = {
  titel: string
  alineas: string[]
}

export type CookieItem = {
  naam: string
  categorie: 'Noodzakelijk' | 'Portaalvoorkeuren' | 'Anonieme statistieken'
  doel: string
  type: string
  bewaartermijn: string
  aanbieder: string
}

export type CookieCategorie = {
  id: string
  titel: string
  badge?: string
  intro: string
  cookies: CookieItem[]
}

export type JuridischDocument = {
  id: string
  titel: string
  lead: string
  blokken: JuridischBlok[]
  cookieCategorieen?: CookieCategorie[]
}

const VERANTWOORDELIJKE =
  'Privatescan en Herniapoli (gezamenlijk: «wij», «ons» of «de zorgaanbieder») zijn verwerkingsverantwoordelijke voor de verwerking van persoonsgegevens in dit patiëntportaal.'

export const COOKIE_CATEGORIEEN: CookieCategorie[] = [
  {
    id: 'noodzakelijk',
    titel: 'Noodzakelijke cookies',
    badge: 'Altijd aan',
    intro:
      'Deze cookies en vergelijkbare technieken zijn strikt noodzakelijk voor de werking, beveiliging en toegangscontrole van het patiëntportaal. Zonder deze technieken kunt u niet veilig inloggen of uw dossier raadplegen. Voor deze categorie is geen toestemming vereist (art. 11.7a Tw / ePrivacy).',
    cookies: [
      {
        naam: 'Sessie- en authenticatiecookies',
        categorie: 'Noodzakelijk',
        doel: 'Houden u veilig ingelogd tijdens uw bezoek, koppelen verzoeken aan uw sessie en beschermen tegen misbruik (onder meer session fixation en CSRF).',
        type: 'First-party, HttpOnly waar mogelijk',
        bewaartermijn: 'Tot einde sessie of maximaal 8 uur',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.cookies.keuze',
        categorie: 'Noodzakelijk',
        doel: 'Bewaart uw cookievoorkeuren, zodat wij uw keuze kunnen respecteren bij volgende bezoeken.',
        type: 'localStorage (vergelijkbaar met cookie)',
        bewaartermijn: '12 maanden of tot u de keuze wijzigt',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.cookies.ts',
        categorie: 'Noodzakelijk',
        doel: 'Registreert het tijdstip van uw cookiekeuze voor audit en hernieuwde toestemmingsvraag.',
        type: 'localStorage (vergelijkbaar met cookie)',
        bewaartermijn: '12 maanden of tot u de keuze wijzigt',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
    ],
  },
  {
    id: 'voorkeuren',
    titel: 'Portaalvoorkeuren',
    badge: 'Optioneel',
    intro:
      'Deze technieken onthouden niet-medische weergavekeuzes. Zij bevatten geen medische inhoud, geen BSN en geen dossiergegevens. Zij worden alleen geplaatst met uw toestemming.',
    cookies: [
      {
        naam: 'pp.a11y.contrast / pp.a11y.letters / pp.a11y.compact',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt toegankelijkheidsinstellingen (contrast, lettergrootte, compacte weergave).',
        type: 'localStorage',
        bewaartermijn: 'Tot u wijzigt of wist',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.theme.merk',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt de gekozen merkweergave (Privatescan / Herniapoli) in de interface.',
        type: 'localStorage',
        bewaartermijn: 'Tot u wijzigt of wist',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.sidebar.ingeklapt',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt of het navigatiemenu is ingeklapt (desktop).',
        type: 'localStorage',
        bewaartermijn: 'Tot u wijzigt of wist',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.onboarding.klaar',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt of de eenmalige welkomst-/onboardingstap is afgerond, zodat die niet telkens opnieuw verschijnt.',
        type: 'localStorage',
        bewaartermijn: 'Tot u wist of opnieuw activeert',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.taal',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt de gekozen taal (Nederlands of Engels).',
        type: 'localStorage',
        bewaartermijn: 'Tot u wijzigt of wist',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
      {
        naam: 'pp.voorwaarden.versie',
        categorie: 'Portaalvoorkeuren',
        doel: 'Onthoudt welke versie van de gebruikersvoorwaarden is geaccepteerd, zodat die niet bij elk bezoek opnieuw wordt gevraagd.',
        type: 'localStorage',
        bewaartermijn: 'Tot een nieuwe versie of tot u wist',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
    ],
  },
  {
    id: 'statistiek',
    titel: 'Anonieme statistieken',
    badge: 'Optioneel',
    intro:
      'Met uw toestemming mogen wij geaggregeerde, niet tot een persoon herleidbare gebruikscijfers verzamelen om het portaal te verbeteren. Wij plaatsen geen marketing- of advertentiecookies en verkopen geen gegevens aan derden.',
    cookies: [
      {
        naam: 'Anonieme gebruiksmeting',
        categorie: 'Anonieme statistieken',
        doel: 'Meet bijvoorbeeld of pagina’s laden en of navigatie werkt, zonder namen, dossiers of medische inhoud.',
        type: 'First-party / geaggregeerde logging',
        bewaartermijn: 'Maximaal 14 maanden in geaggregeerde vorm',
        aanbieder: 'Patiëntportaal (zorgaanbieder)',
      },
    ],
  },
  {
    id: 'marketing',
    titel: 'Marketing & reclame',
    badge: 'Niet in gebruik',
    intro:
      'Dit patiëntportaal plaatst geen marketing-, tracking- of advertentiecookies van derden. Er worden geen profileringen voor reclame gemaakt.',
    cookies: [],
  },
]

export const DOCUMENTEN: Record<string, JuridischDocument> = {
  privacy: {
    id: 'privacy',
    titel: 'Privacybeleid',
    lead: `Versie ${JURIDISCH_VERSIE} · Laatst bijgewerkt op ${JURIDISCH_DATUM}. Dit beleid informeert u over de verwerking van persoonsgegevens in het patiëntportaal van Privatescan en Herniapoli.`,
    blokken: [
      {
        titel: '1. Wie is verantwoordelijk?',
        alineas: [
          VERANTWOORDELIJKE,
          'Voor vragen over privacy kunt u terecht via het portaal (Help) of telefonisch: Privatescan 074 – 255 26 80 en Herniapoli 074 – 8200 100 (werkdagen tijdens openingstijden). U kunt ook schriftelijk contact opnemen via het adres dat op onze websites en facturen staat vermeld.',
          'Indien een functionaris gegevensbescherming (FG) is aangewezen, vermelden wij diens bereikbaarheid op verzoek via bovenstaande contactkanalen.',
        ],
      },
      {
        titel: '2. Welke gegevens verwerken wij?',
        alineas: [
          'In het patiëntportaal kunnen onder meer de volgende categorieën persoonsgegevens worden verwerkt:',
          'Identificatie- en contactgegevens: naam, geboortedatum, geslacht, adres, telefoonnummer, e-mailadres en inloggegevens.',
          'Zorg- en dossiergegevens: afspraken, zorgtrajecten, vragenlijsten, berichten met het zorgteam, documenten, beeldmateriaal (zoals MRI), factuurstatus en machtigingen.',
          'Technische en beveiligingsgegevens: IP-adres, apparaat-/browserinformatie, loggegevens van toegang en inzage, authenticatiegebeurtenissen (waaronder 2FA) en cookie-/voorkeurskeuzes.',
          'Wij vragen en verwerken geen gegevens die voor de zorgverlening of portaalveiligheid niet nodig zijn. Medische inhoud wordt niet in cookies opgeslagen.',
        ],
      },
      {
        titel: '3. Doeleinden en grondslagen',
        alineas: [
          'Wij verwerken persoonsgegevens uitsluitend voor vastgestelde doelen en op een rechtmatige grondslag (AVG art. 6 en, waar van toepassing, art. 9):',
          'Zorgverlening en patiëntcommunicatie — uitvoering van de behandelovereenkomst / WGBO en noodzakelijke verwerking van gezondheidsgegevens voor zorg (AVG art. 9 lid 2 onder h, met passende waarborgen).',
          'Toegang tot en beveiliging van het portaal — gerechtvaardigd belang en/of uitvoering van de overeenkomst; technische en organisatorische beveiliging (AVG art. 32).',
          'Wettelijke verplichtingen — onder meer bewaarplichten in de zorg, fiscale administratie en meldplichten.',
          'Portaalverbetering op basis van anonieme of gepseudonimiseerde statistieken — uitsluitend met toestemming wanneer cookies/vergelijkbare technieken daarvoor nodig zijn.',
          'Weergavevoorkeuren in het portaal — toestemming, voor zover niet strikt noodzakelijk.',
        ],
      },
      {
        titel: '4. Delen met derden',
        alineas: [
          'Wij delen gegevens alleen als dat nodig is voor zorg, portaalwerking of wetgeving, of als u daar toestemming voor geeft (bijvoorbeeld bij het delen van documenten via de deelfunctie).',
          'Mogelijke ontvangers: zorgverleners binnen uw zorgtraject, gemachtigde personen die u zelf machtigt, ICT-/hostingleveranciers die namens ons verwerken (verwerkersovereenkomst), en instanties voor zover de wet dat verplicht.',
          'Doorgifte buiten de EER vindt alleen plaats met passende waarborgen (zoals een adequaatheidsbesluit of standaardcontractbepalingen), of wanneer dit noodzakelijk is voor uw behandeling (bijvoorbeeld zorg in Duitsland binnen het Herniapoli-traject) op basis van de toepasselijke uitzonderingen.',
        ],
      },
      {
        titel: '5. Bewaartermijnen',
        alineas: [
          'Medische gegevens bewaren wij volgens de wettelijke bewaartermijnen voor patiëntendossiers (in beginsel vijftien jaar na einde behandeling, of langer indien dat voor goede zorgverlening nodig is).',
          'Account-, log- en beveiligingsgegevens bewaren wij zo lang als nodig voor toegang, fraudepreventie, audit en geschilbeslechting, en daarna niet langer dan noodzakelijk.',
          'Cookiekeuzes en optionele voorkeuren: zie het cookiebeleid. U kunt optionele voorkeuren altijd intrekken via Cookievoorkeuren op de cookiepagina.',
        ],
      },
      {
        titel: '6. Beveiliging',
        alineas: [
          'Wij treffen passende technische en organisatorische maatregelen, waaronder versleutelde verbindingen (HTTPS), toegangscontrole, logging van inzage, sessiebeveiliging en het principe dat medische gegevens niet in cookies of onbeveiligde webstorage worden geplaatst.',
          'U bent zelf verantwoordelijk voor het geheimhouden van inloggegevens en voor het veilig afmelden op gedeelde apparaten.',
        ],
      },
      {
        titel: '7. Uw rechten',
        alineas: [
          'U heeft onder de AVG onder meer recht op inzage, rectificatie, wissing (binnen wettelijke grenzen van het medisch dossier), beperking van de verwerking, dataportabiliteit en bezwaar tegen verwerkingen op grond van gerechtvaardigd belang.',
          'Waar verwerking op toestemming berust, mag u die toestemming te allen tijde intrekken zonder dat dit de rechtmatigheid van eerdere verwerking aantast.',
          'Voor verzoeken rond uw medisch dossier gelden tevens de regels van de WGBO. Niet elk verzoek tot wissing kan worden ingewilligd als bewaarplicht of zorgcontinuïteit zich daartegen verzet.',
          'U heeft het recht een klacht in te dienen bij de Autoriteit Persoonsgegevens (autoriteitpersoonsgegevens.nl). Wij stellen het op prijs als u eerst contact met ons opneemt, zodat wij u kunnen helpen.',
        ],
      },
      {
        titel: '8. Minderjarigen en gemachtigden',
        alineas: [
          'Het portaal is bedoeld voor patiënten (en hun wettelijke vertegenwoordigers of door de patiënt gemachtigde personen) in het kader van zorg bij Privatescan en/of Herniapoli.',
          'Gemachtigden zien en doen alleen wat binnen de verleende machtiging valt. Activiteiten van gemachtigden kunnen worden gelogd in het kader van inzage-audit.',
        ],
      },
      {
        titel: '9. Wijzigingen',
        alineas: [
          `Wij kunnen dit privacybeleid wijzigen. De actuele versie (${JURIDISCH_VERSIE}) staat altijd in het portaal. Bij materiële wijzigingen informeren wij u via het portaal of een ander passend kanaal.`,
        ],
      },
    ],
  },

  cookies: {
    id: 'cookies',
    titel: 'Cookiebeleid',
    lead: `Versie ${JURIDISCH_VERSIE} · Laatst bijgewerkt op ${JURIDISCH_DATUM}. Dit beleid legt uit welke cookies en vergelijkbare technieken (zoals localStorage) het patiëntportaal gebruikt.`,
    cookieCategorieen: COOKIE_CATEGORIEEN,
    blokken: [
      {
        titel: '1. Wat zijn cookies?',
        alineas: [
          'Cookies zijn kleine tekstbestanden die via uw browser worden opgeslagen. Vergelijkbare technieken (zoals localStorage) kunnen eenzelfde functie hebben. In dit beleid noemen wij die gezamenlijk «cookies», tenzij anders aangegeven.',
          'Cookies kunnen noodzakelijk zijn voor de werking van de dienst, of optioneel zijn voor voorkeuren of statistieken. Marketingcookies gebruiken wij in dit patiëntportaal niet.',
        ],
      },
      {
        titel: '2. Wie is verantwoordelijk?',
        alineas: [
          VERANTWOORDELIJKE,
          'Vragen over cookies kunt u stellen via Help in het portaal of telefonisch via Privatescan 074 – 255 26 80 en Herniapoli 074 – 8200 100.',
        ],
      },
      {
        titel: '3. Toestemming en noodzakelijke cookies',
        alineas: [
          'Noodzakelijke cookies plaatsen wij op grond van de uitzondering voor strikt noodzakelijke opslag (Telecommunicatiewet / ePrivacy). Daarvoor is geen voorafgaande toestemming vereist.',
          'Voor portaalvoorkeuren en anonieme statistieken vragen wij vooraf uw toestemming via de cookiebanner. U kunt die toestemming later wijzigen of intrekken via «Cookievoorkeuren» op deze pagina.',
          'Het weigeren van optionele cookies heeft geen invloed op toegang tot medische informatie, maar sommige weergavevoorkeuren worden dan niet onthouden.',
        ],
      },
      {
        titel: '4. Geen medische gegevens in cookies',
        alineas: [
          'Medische gegevens, BSN, berichteninhoud en dossierstukken worden nooit in cookies of localStorage geplaatst. Die gegevens worden via beveiligde verbindingen en geautoriseerde sessies ontsloten.',
        ],
      },
      {
        titel: '5. Uw keuzes beheren',
        alineas: [
          'Via Cookievoorkeuren op deze pagina opent u opnieuw de cookiebanner. U kunt ook cookies en sitegegevens wissen via uw browserinstellingen; daarna kan het portaal opnieuw om toestemming vragen.',
          'Hieronder vindt u per categorie welke cookies en vergelijkbare technieken wij gebruiken.',
        ],
      },
      {
        titel: '6. Wijzigingen',
        alineas: [
          `Bij wijzigingen van dit cookiebeleid passen wij de versie en datum aan (huidig: ${JURIDISCH_VERSIE}, ${JURIDISCH_DATUM}). Relevante wijzigingen in cookiegebruik maken wij kenbaar via de cookiebanner of het portaal.`,
        ],
      },
    ],
  },

  voorwaarden: {
    id: 'voorwaarden',
    titel: 'Gebruikersvoorwaarden',
    lead: `Versie ${JURIDISCH_VERSIE} · Laatst bijgewerkt op ${JURIDISCH_DATUM}. Door het patiëntportaal te gebruiken, gaat u akkoord met deze voorwaarden.`,
    blokken: [
      {
        titel: '1. Toepasselijkheid',
        alineas: [
          'Deze gebruikersvoorwaarden gelden voor het gebruik van het digitale patiëntportaal van Privatescan en Herniapoli («het portaal»).',
          'Aanvullend gelden de behandelovereenkomst, het privacybeleid, het cookiebeleid en de disclaimer. Bij strijd prevaleren specifieke zorgafspraken en dwingend recht.',
        ],
      },
      {
        titel: '2. Doel van het portaal',
        alineas: [
          'Het portaal ondersteunt u bij niet-spoedeisende zorgzaken: afspraken inzien, documenten en beelden raadplegen, vragenlijsten invullen, berichten uitwisselen met het zorgteam en machtigingen beheren.',
          'Het portaal is geen spoedkanaal, geen vervanging van een consult en geen diagnostische dienst op zichzelf.',
        ],
      },
      {
        titel: '3. Account en toegang',
        alineas: [
          'Toegang is persoonlijk en bestemd voor de patiënt of een door de patiënt (of wettelijk vertegenwoordiger) gemachtigde persoon.',
          'U bent verplicht juiste gegevens te verstrekken, inlogmiddelen geheim te houden en vermoedelijk misbruik onmiddellijk te melden via Help of telefonisch.',
          'Wij mogen de toegang (tijdelijk) beperken bij beveiligingsrisico’s, misbruik, of wanneer dat nodig is voor onderhoud of wettelijke verplichtingen.',
        ],
      },
      {
        titel: '4. Geoorloofd gebruik',
        alineas: [
          'U gebruikt het portaal alleen voor legitieme zorggerelateerde doelen en respectueert de privacy van anderen.',
          'Het is niet toegestaan het portaal te misbruiken, te verstoren, te hacken, geautomatiseerd te scrapen, of berichten te sturen die dreigend, onrechtmatig of medisch spoedeisend van aard zijn (spoed hoort via 112 / huisartsenpost).',
          'Documenten die u uploadt of deelt, moeten relevant zijn voor uw zorg. U bent verantwoordelijk voor de juistheid van wat u zelf aanlevert en voor de ontvangers die u kiest bij delen.',
        ],
      },
      {
        titel: '5. Beschikbaarheid',
        alineas: [
          'Wij streven naar een goed bereikbaar portaal, maar garanderen geen ononderbroken beschikbaarheid. Onderhoud, storingen of overmacht kunnen het portaal (deels) onbereikbaar maken.',
          'Bij urgente zorgvragen belt u altijd de daarvoor bestemde spoedkanalen; wacht niet op het portaal.',
        ],
      },
      {
        titel: '6. Intellectuele eigendom',
        alineas: [
          'Het portaal, de vormgeving, software en merken (waaronder Privatescan en Herniapoli) zijn beschermd. Zonder toestemming mag u die niet kopiëren, wijzigen of commercieel hergebruiken.',
          'Uw eigen medische gegevens blijven onderworpen aan de rechten en plichten uit de AVG en WGBO; dit artikel beperkt die rechten niet.',
        ],
      },
      {
        titel: '7. Aansprakelijkheid',
        alineas: [
          'Wij zijn niet aansprakelijk voor schade die voortvloeit uit onjuist of onvolledig gebruik van het portaal, het niet nakomen van deze voorwaarden, of uit het gebruik van het portaal voor spoedgevallen.',
          'Voor zover aansprakelijkheid niet wettelijk kan worden uitgesloten, is die beperkt tot hetgeen dwingend recht toelaat. Niets in deze voorwaarden beperkt aansprakelijkheid voor opzet of bewuste roekeloosheid.',
        ],
      },
      {
        titel: '8. Wijzigingen en beëindiging',
        alineas: [
          `Wij kunnen deze voorwaarden wijzigen. De actuele versie (${JURIDISCH_VERSIE}) staat in het portaal. Bij een materiële nieuwe versie kunnen wij u vragen opnieuw akkoord te geven voordat u het portaal blijft gebruiken.`,
          'Bij beëindiging van de behandelrelatie of het account blijven wettelijke bewaarplichten en dossierrechten onverlet.',
        ],
      },
      {
        titel: '9. Toepasselijk recht',
        alineas: [
          'Op deze voorwaarden is Nederlands recht van toepassing, onverminderd dwingende bepalingen die u als consument of patiënt beschermen. Geschillen worden voorgelegd aan de bevoegde rechter in Nederland, tenzij dwingend recht anders bepaalt.',
        ],
      },
    ],
  },

  disclaimer: {
    id: 'disclaimer',
    titel: 'Disclaimer',
    lead: `Versie ${JURIDISCH_VERSIE} · Laatst bijgewerkt op ${JURIDISCH_DATUM}. Lees deze disclaimer zorgvuldig voordat u het patiëntportaal gebruikt.`,
    blokken: [
      {
        titel: '1. Geen spoedzorg',
        alineas: [
          'Dit patiëntportaal is niet bedoeld voor acute of levensbedreigende situaties. Bij spoed belt u 112. Bij dringende zorgvragen buiten spoed belt u uw huisartsenpost of de aangegeven zorgtelefoonnummers.',
          'Berichten, uploads of formulieren in het portaal worden niet continu bemand als alarmcentrale. Reken niet op een directe medische reactie.',
        ],
      },
      {
        titel: '2. Geen vervanging van medisch advies',
        alineas: [
          'Informatie in het portaal (inclusief documenten, uitslagen en algemene toelichtingen) vervangt geen persoonlijk medisch advies, diagnose of behandeling door een bevoegde zorgverlener.',
          'Twijfelt u over een uitslag of klacht, neem dan contact op met uw zorgverlener. Neem geen medische beslissingen uitsluitend op basis van portaalteksten.',
        ],
      },
      {
        titel: '3. Juistheid en volledigheid',
        alineas: [
          'Wij stellen ons in om informatie correct en actueel te tonen. Desondanks kan informatie onvolledig, vertraagd of — door technische of administratieve oorzaken — tijdelijk onjuist zijn.',
          'Bij twijfel over afspraakdetails, voorbereiding of medische instructies geldt de bevestiging van uw zorgverlener of de telefonische toelichting.',
        ],
      },
      {
        titel: '4. Beschikbaarheid en techniek',
        alineas: [
          'Het portaal kan tijdelijk niet beschikbaar zijn door onderhoud, storingen, netwerkproblemen of overmacht. Wij aanvaarden geen aansprakelijkheid voor gevolgschade door tijdelijke onbeschikbaarheid, voor zover de wet dat toelaat.',
        ],
      },
      {
        titel: '5. Links en derden',
        alineas: [
          'Het portaal kan verwijzen naar externe websites, kaarten of diensten (bijvoorbeeld route-informatie). Voor de inhoud en privacypraktijken van die derden zijn wij niet verantwoordelijk.',
        ],
      },
      {
        titel: '6. Aansprakelijkheid',
        alineas: [
          'Voor zover wettelijk toegestaan sluiten Privatescan en Herniapoli aansprakelijkheid uit voor schade die voortvloeit uit het gebruik of de onmogelijkheid tot gebruik van het portaal, behoudens voor zover die schade het gevolg is van opzet of bewuste roekeloosheid.',
          'Dwingende wettelijke rechten van patiënten en consumenten blijven onverkort van toepassing.',
        ],
      },
      {
        titel: '7. Contact',
        alineas: [
          'Vragen over deze disclaimer of over het portaal: via Help in het portaal, Privatescan 074 – 255 26 80 of Herniapoli 074 – 8200 100.',
        ],
      },
    ],
  },
}

export function haalDocument(id: string | undefined): JuridischDocument {
  if (id === 'gegevensverwerking') {
    const privacy = DOCUMENTEN.privacy!
    return {
      ...privacy,
      id: 'gegevensverwerking',
      titel: 'Gegevensverwerking',
    }
  }
  return DOCUMENTEN[id ?? 'privacy'] ?? DOCUMENTEN.privacy!
}
