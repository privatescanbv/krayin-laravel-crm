/** Body voor de patient-API: antwoorden plus handtekening, zodat het CRM het ondertekende document kan maken. */
export function vragenlijstSubmitBody(
  antwoorden: Record<string, string>,
  handtekening: string,
): { answers: Record<string, string>; handtekening: string; signature: string } {
  return {
    answers: antwoorden,
    handtekening,
    signature: handtekening,
  }
}
