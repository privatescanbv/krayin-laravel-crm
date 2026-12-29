/**
 * Gezondheidsvragenlijst (GVL) zoals in het bestaande patiëntformulier.
 * Veldnamen volgen het CRM-formulier, zodat antwoorden later 1-op-1 kunnen.
 */

import type { VragenlijstStap, Vraag } from '@/api/types'

function jaNee(
  id: string,
  tekst: string,
  extra?: Partial<Vraag>,
): Vraag {
  return { id, tekst, type: 'ja-nee', verplicht: true, opties: ['Ja', 'Nee'], ...extra }
}

function toelichting(id: string, tekst: string, vraagId: string, waarde = 'ja'): Vraag {
  return {
    id,
    tekst,
    type: 'tekst',
    verplicht: true,
    meerregels: true,
    zichtbaarAls: { vraagId, waarde },
  }
}

export function gvlStappen(): VragenlijstStap[] {
  return [
    {
      id: 'stap-1',
      titel: 'Persoonsgegevens',
      vragen: [
        {
          id: 'aanhef',
          tekst: 'Aanhef',
          type: 'keuze',
          verplicht: true,
          opties: ['Dhr.', 'Mevr.', 'Anders'],
        },
        { id: 'achternaam', tekst: 'Achternaam', type: 'tekst', verplicht: true },
        { id: 'meisjes_achternaam', tekst: 'Meisjes achternaam', type: 'tekst', verplicht: false },
        {
          id: 'voorletters_roepnaam',
          tekst: 'Voorletters en roepnaam',
          type: 'tekst',
          verplicht: true,
        },
        {
          id: 'geboortedatum',
          tekst: 'Geboortedatum',
          type: 'tekst',
          verplicht: true,
          placeholder: 'dd-mm-jjjj',
        },
        {
          id: 'geslacht',
          tekst: 'Geslacht',
          type: 'keuze',
          verplicht: true,
          opties: ['M', 'V'],
        },
        { id: 'lengte', tekst: 'Lengte (cm)', type: 'getal', verplicht: true, placeholder: 'bijv. 180' },
        { id: 'gewicht', tekst: 'Gewicht (kg)', type: 'getal', verplicht: true, placeholder: 'bijv. 78' },
        { id: 'adres', tekst: 'Adres', type: 'tekst', verplicht: true },
        { id: 'postcode', tekst: 'Postcode', type: 'tekst', verplicht: true },
        { id: 'woonplaats', tekst: 'Woonplaats', type: 'tekst', verplicht: true },
        { id: 'land', tekst: 'Land', type: 'tekst', verplicht: true },
        {
          id: 'telefoon',
          tekst: 'Telefoon',
          type: 'tekst',
          verplicht: true,
          placeholder: '+316 11241188',
        },
        { id: 'mobiel', tekst: 'Mobiel', type: 'tekst', verplicht: false },
        { id: 'email', tekst: 'E-mail', type: 'tekst', verplicht: true },
        { id: 'beroep', tekst: 'Beroep', type: 'tekst', verplicht: false },
      ],
    },
    {
      id: 'stap-2',
      titel: 'Gezondheid & Erfelijkheden',
      vragen: [
        jaNee('step2_heeft_klachten', 'Heeft u momenteel klachten?'),
        toelichting('step2_klachten_beschrijving', 'Welke klachten heeft u momenteel?', 'step2_heeft_klachten'),
        jaNee(
          'step2_onder_behandeling',
          'Bent u momenteel onder behandeling of controle van een arts / specialist?',
        ),
        toelichting(
          'step2_behandeling_beschrijving',
          'Bij welke arts/specialist en waarom?',
          'step2_onder_behandeling',
        ),
        jaNee('step2_geopereerd', 'Bent u ooit geopereerd?'),
        toelichting('step2_geopereerd_beschrijving', 'Waar aan / wanneer?', 'step2_geopereerd'),
        jaNee('step2_infectieziekte', 'Heeft u een infectieziekte (HIV/Hepatitis)?'),
        toelichting(
          'step2_infectieziekte_beschrijving',
          'Welke infectieziekte?',
          'step2_infectieziekte',
        ),
        jaNee('step2_heeft_allergieen', 'Heeft u allergieën?'),
        toelichting('step2_allergieen_beschrijving', 'Welke medicijnen?', 'step2_heeft_allergieen'),
        jaNee('step2_gebruikt_medicatie', 'Gebruikt u medicijnen?'),
        toelichting(
          'step2_medicatie_beschrijving',
          'Welke / waarvoor / dosering?',
          'step2_gebruikt_medicatie',
        ),
        jaNee('step2_rookt', 'Rookt u?'),
        toelichting(
          'step2_roken_beschrijving',
          'Aantal (per dag / per week / per maand)',
          'step2_rookt',
        ),
        jaNee('step2_familie_kanker', 'Komt / kwam er in de naaste familie kanker voor?'),
        toelichting(
          'step2_familie_kanker_beschrijving',
          'Bij wie en welke leeftijd?',
          'step2_familie_kanker',
        ),
        jaNee(
          'step2_familie_hartvaat',
          'Komt / kwam er in naaste familie hart- en/of vaatziekten voor?',
        ),
        toelichting(
          'step2_familie_hartvaat_beschrijving',
          'Bij wie en welke leeftijd?',
          'step2_familie_hartvaat',
        ),
        jaNee(
          'step2_familie_erfelijk',
          'Komt / kwam er in naaste familie andere erfelijke aandoeningen voor?',
        ),
        toelichting(
          'step2_familie_erfelijk_beschrijving',
          'Bij wie en welke leeftijd?',
          'step2_familie_erfelijk',
        ),
        jaNee('step2_zwanger', 'Bent u zwanger / Geeft u borstvoeding?'),
        jaNee('step2_diabetes', 'Heeft u diabetes?'),
        jaNee('step2_freestyle_libre', 'Maakt u gebruik van een FreeStyle Libre?', {
          verplicht: true,
          zichtbaarAls: { vraagId: 'step2_diabetes', waarde: 'ja' },
        }),
      ],
    },
    {
      id: 'stap-3',
      titel: 'Contra-indicaties',
      vragen: [
        jaNee('step3_glaucoom', 'Heeft u glaucoom?'),
        jaNee('step3_allergisch_jodium', 'Bent u allergisch voor jodium?'),
        jaNee('step3_gebruikt_metformine', 'Gebruikt u Metformine?'),
        toelichting(
          'step3_metformine_beschrijving',
          'Beschrijving Metformine',
          'step3_gebruikt_metformine',
        ),
        jaNee('step3_gehad_katheterisatie', 'Heeft u ooit een hartkatheterisatie gehad?'),
        toelichting(
          'step3_katheterisatie_beschrijving',
          'Beschrijving hartkatheterisatie',
          'step3_gehad_katheterisatie',
        ),
        jaNee('step3_heeft_metaal', 'Heeft u metaal in uw lichaam?'),
        toelichting('step3_metaal_beschrijving', 'Beschrijving metaal', 'step3_heeft_metaal'),
        jaNee('step3_werkt_met_metaal', 'Werkt u beroepsmatig met metaal?'),
        toelichting(
          'step3_werkt_met_metaal_beschrijving',
          'Beschrijving werk met metaal',
          'step3_werkt_met_metaal',
        ),
        jaNee('step3_gehad_mri', 'Heeft u ooit een MRI-onderzoek gehad?'),
        toelichting('step3_mri_beschrijving', 'Beschrijving MRI-onderzoek', 'step3_gehad_mri'),
        jaNee('step3_heeft_hartkleppen', 'Heeft u kunstmatige hartkleppen?'),
        toelichting(
          'step3_hartkleppen_beschrijving',
          'Beschrijving hartkleppen',
          'step3_heeft_hartkleppen',
        ),
        jaNee('step3_heeft_pacemaker', 'Heeft u een pacemaker?'),
        toelichting(
          'step3_pacemaker_beschrijving',
          'Beschrijving pacemaker',
          'step3_heeft_pacemaker',
        ),
        jaNee('step3_heeft_stent', 'Heeft u een stent of een vaatklem?'),
        toelichting('step3_stent_beschrijving', 'Beschrijving stent', 'step3_heeft_stent'),
        jaNee('step3_heeft_gehoorapparaat', 'Heeft u een gehoorapparaat of gehoorimplantaat?'),
        toelichting(
          'step3_gehoorapparaat_beschrijving',
          'Beschrijving gehoorapparaat',
          'step3_heeft_gehoorapparaat',
        ),
        jaNee('step3_heeft_piercing', 'Heeft u piercings / heeft u tatoeages ?'),
        toelichting('step3_piercing_beschrijving', 'Wanneer gezet?', 'step3_heeft_piercing'),
        jaNee('step3_heeft_spiraal', 'Heeft u een spiraal?'),
        toelichting('step3_spiraal_beschrijving', 'Koper / mirena', 'step3_heeft_spiraal'),
        jaNee('step3_claustrofobisch', 'Bent u claustrofobisch?'),
        jaNee('step3_wil_rustgevend', 'Is het noodzakelijk dat u een rustgevend middel krijgt?'),
        jaNee('step3_neemt_gezelschap', 'Neemt u gezelschap mee?'),
        jaNee('step3_kan_stil_liggen', 'Kunt u langere tijd stil liggen op uw rug?'),
        toelichting(
          'step3_stil_liggen_beschrijving',
          'Beschrijving stil liggen',
          'step3_kan_stil_liggen',
          'nee',
        ),
      ],
    },
    {
      id: 'stap-4',
      titel: 'Toestemming',
      vragen: [
        jaNee(
          'step4_contrast_toestemming',
          'Ik geef toestemming voor het toedienen van contrastmiddel?',
        ),
        jaNee(
          'step4_onderzoek_toestemming',
          'Ik geef toestemming voor het uitvoeren van de onderzoeken?',
        ),
        jaNee('step4_waarheid_toestemming', 'Ik heb alle vragen naar waarheid ingevuld?'),
        { id: 'step4_toelichting', tekst: 'Toelichting', type: 'tekst', verplicht: false, meerregels: true },
      ],
    },
  ]
}

export function isGvlFormulier(typeId: string, titel: string): boolean {
  const type = typeId.toLowerCase()
  const naam = titel.toLowerCase()
  return type === 'gvl' || type === 'privatescan' || naam.includes('gezondheidsvragenlijst')
}

export function vragenlijstAlsTekst(
  titel: string,
  stappen: VragenlijstStap[],
  antwoorden: Record<string, string>,
  handtekening: string,
): string {
  const regels = [titel, '']
  for (const stap of stappen) {
    regels.push(stap.titel)
    for (const vraag of stap.vragen) {
      if (vraag.zichtbaarAls && antwoorden[vraag.zichtbaarAls.vraagId] !== vraag.zichtbaarAls.waarde) {
        continue
      }
      const waarde = antwoorden[vraag.id]?.trim()
      if (!waarde) continue
      regels.push(`${vraag.tekst}: ${waarde}`)
    }
    regels.push('')
  }
  if (handtekening.trim()) {
    regels.push(
      handtekening.startsWith('data:image/')
        ? 'Handtekening: getekend'
        : `Handtekening: ${handtekening.trim()}`,
    )
  }
  return regels.join('\n')
}
