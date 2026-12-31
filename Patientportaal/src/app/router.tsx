import { Navigate, Route, Routes } from 'react-router-dom'
import { BeschermdeRoute } from '@/auth/BeschermdeRoute'
import { AppSchil } from '@/ontwerp/AppSchil'
import { OverzichtPagina } from '@/schermen/overzicht/OverzichtPagina'
import { AfsprakenPagina } from '@/schermen/afspraken/AfsprakenPagina'
import { AfspraakDetailPagina } from '@/schermen/afspraken/AfspraakDetailPagina'
import { ZorgPagina } from '@/schermen/zorg/ZorgPagina'
import { ZorgDetailPagina } from '@/schermen/zorg/ZorgDetailPagina'
import { ZorgTaakPagina } from '@/schermen/zorg/ZorgTaakPagina'
import { OvereenkomstPagina } from '@/schermen/zorg/OvereenkomstPagina'
import { BetalingPagina } from '@/schermen/zorg/BetalingPagina'
import { DossierPagina } from '@/schermen/dossier/DossierPagina'
import { BestandenPagina } from '@/schermen/bestanden/BestandenPagina'
import { BestandDetailPagina } from '@/schermen/bestanden/BestandDetailPagina'
import { UploadPagina } from '@/schermen/bestanden/UploadPagina'
import { BerichtenPagina } from '@/schermen/berichten/BerichtenPagina'
import { ConversatiePagina } from '@/schermen/berichten/ConversatiePagina'
import { NieuwBerichtPagina } from '@/schermen/berichten/NieuwBerichtPagina'
import { AccountPagina } from '@/schermen/account/AccountPagina'
import { NotificatiesPagina } from '@/schermen/account/NotificatiesPagina'
import { HelpPagina } from '@/schermen/help/HelpPagina'
import { ToegankelijkheidPagina } from '@/schermen/toegankelijkheid/ToegankelijkheidPagina'
import { ToestemmingenPagina } from '@/schermen/toestemmingen/ToestemmingenPagina'
import { VragenlijstenOverzicht } from '@/schermen/vragenlijsten/VragenlijstenOverzicht'
import { VragenlijstInvullen } from '@/schermen/vragenlijsten/VragenlijstInvullen'
import { MachtigingenPagina } from '@/schermen/machtigingen/MachtigingenPagina'
import { MachtigingUitnodigen } from '@/schermen/machtigingen/MachtigingUitnodigen'
import { MachtigingDetail } from '@/schermen/machtigingen/MachtigingDetail'
import { UitnodigingLanding } from '@/schermen/machtigingen/UitnodigingLanding'
import { DelenWizard } from '@/schermen/delen/DelenWizard'
import { DeelHistoriePagina } from '@/schermen/delen/DeelHistoriePagina'
import { AdresboekPagina } from '@/schermen/delen/AdresboekPagina'
import { ExternGedeeldPagina } from '@/schermen/delen/ExternGedeeldPagina'
import { DeelVoorstelPagina } from '@/schermen/delen/DeelVoorstelPagina'
import { MriViewerPagina } from '@/schermen/mri/MriViewerPagina'
import { JuridischePagina } from '@/schermen/juridisch/JuridischePagina'
import { InloggenPagina } from '@/schermen/auth/InloggenPagina'
import { TweedeFactorPagina } from '@/schermen/auth/TweedeFactorPagina'
import { UitgelogdPagina } from '@/schermen/auth/UitgelogdPagina'
import { StoringPagina } from '@/schermen/auth/StoringPagina'
import { ImpersonatiePagina } from '@/schermen/auth/ImpersonatiePagina'
import { DossierKiezenPagina } from '@/schermen/auth/DossierKiezenPagina'
import { VoorwaardenPagina } from '@/schermen/auth/VoorwaardenPagina'
import { ActiverenPagina } from '@/schermen/auth/ActiverenPagina'
import { InfokaartenPagina } from '@/schermen/zorg/InfokaartenPagina'
import { InfokaartDetailPagina } from '@/schermen/zorg/InfokaartDetailPagina'
import { ToegangPagina } from '@/schermen/account/ToegangPagina'
import { EmailBevestigenPagina } from '@/schermen/account/EmailBevestigenPagina'

export function AppRouter() {
  return (
    <Routes>
      <Route path="/storing" element={<StoringPagina />} />
      <Route path="/auth/inloggen" element={<InloggenPagina />} />
      <Route path="/auth/2fa" element={<TweedeFactorPagina />} />
      <Route path="/auth/uitgelogd" element={<UitgelogdPagina />} />
      <Route path="/auth/impersonate" element={<ImpersonatiePagina />} />
      <Route path="/auth/activeren" element={<ActiverenPagina />} />
      <Route path="/auth/voorwaarden" element={<VoorwaardenPagina />} />
      <Route path="/juridisch/:document" element={<JuridischePagina />} />
      <Route path="/machtiging/uitnodiging" element={<UitnodigingLanding />} />
      <Route path="/machtiging-accepteren" element={<UitnodigingLanding />} />
      <Route path="/gedeeld/:token" element={<ExternGedeeldPagina />} />
      <Route path="/gedeeld" element={<ExternGedeeldPagina />} />

      <Route element={<BeschermdeRoute />}>
        <Route path="/auth/dossier-kiezen" element={<DossierKiezenPagina />} />
      </Route>

      <Route element={<BeschermdeRoute />}>
        <Route element={<AppSchil />}>
          <Route index element={<OverzichtPagina />} />
          <Route path="afspraken" element={<AfsprakenPagina />} />
          <Route path="afspraken/:id" element={<AfspraakDetailPagina />} />
          <Route path="zorg" element={<ZorgPagina />} />
          <Route path="zorg/:id" element={<ZorgDetailPagina />} />
          <Route path="zorg/:id/infokaarten" element={<InfokaartenPagina />} />
          <Route path="zorg/:id/infokaarten/:kaartId" element={<InfokaartDetailPagina />} />
          <Route path="zorg/:id/overeenkomst" element={<OvereenkomstPagina />} />
          <Route path="zorg/:id/taak/betaling" element={<BetalingPagina />} />
          <Route path="zorg/:id/taak/:taakId" element={<ZorgTaakPagina />} />
          <Route path="dossier" element={<DossierPagina />} />
          <Route path="bestanden" element={<BestandenPagina />} />
          <Route path="bestanden/upload" element={<UploadPagina />} />
          <Route path="bestanden/delen" element={<DelenWizard />} />
          <Route path="bestanden/deelhistorie" element={<DeelHistoriePagina />} />
          <Route path="bestanden/deelvoorstel" element={<DeelVoorstelPagina />} />
          <Route path="bestanden/:id" element={<BestandDetailPagina />} />
          <Route path="berichten" element={<BerichtenPagina />} />
          <Route path="berichten/nieuw" element={<NieuwBerichtPagina />} />
          <Route path="berichten/:id" element={<ConversatiePagina />} />
          <Route path="account" element={<AccountPagina />} />
          <Route path="account/toegang" element={<ToegangPagina />} />
          <Route path="e-mailadres-bevestigen" element={<EmailBevestigenPagina />} />
          <Route path="account/notificaties" element={<NotificatiesPagina />} />
          <Route path="help" element={<HelpPagina />} />
          <Route path="toegankelijkheid" element={<ToegankelijkheidPagina />} />
          <Route path="toestemmingen" element={<ToestemmingenPagina />} />
          <Route path="vragenlijsten" element={<VragenlijstenOverzicht />} />
          <Route path="vragenlijsten/:id" element={<VragenlijstInvullen />} />
          <Route path="machtigingen" element={<MachtigingenPagina />} />
          <Route path="machtigingen/uitnodigen" element={<MachtigingUitnodigen />} />
          <Route path="machtigingen/:id" element={<MachtigingDetail />} />
          <Route path="adresboek" element={<AdresboekPagina />} />
          <Route path="mri/:id" element={<MriViewerPagina />} />
        </Route>
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
