/** The events of the candidates' privacy rights Reclutamiento writes to the audit trail, as the trail reads them (spread into lib/audit.ts). */
export const RECRUITMENT_AUDIT_LABELS: Record<string, string> = {
    'recruitment.candidate_rectified':
        'Datos de un candidato corregidos a su petición',
    'recruitment.candidate_data_cancelled':
        'Datos de un candidato cancelados a su petición',
    'recruitment.talent_pool_left': 'Un candidato salió de la bolsa de talento',
};
