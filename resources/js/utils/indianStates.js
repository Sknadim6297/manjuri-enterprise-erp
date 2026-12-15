/** GST state code map (names + common aliases → 2-digit GSTIN state code). */
const STATE_MAP = {
    'jammu and kashmir': '01',
    jk: '01',
    'himachal pradesh': '02',
    hp: '02',
    punjab: '03',
    pb: '03',
    chandigarh: '04',
    ch: '04',
    uttarakhand: '05',
    ua: '05',
    uk: '05',
    haryana: '06',
    hr: '06',
    delhi: '07',
    dl: '07',
    rajasthan: '08',
    rj: '08',
    'uttar pradesh': '09',
    up: '09',
    bihar: '10',
    br: '10',
    sikkim: '11',
    sk: '11',
    'arunachal pradesh': '12',
    ar: '12',
    nagaland: '13',
    nl: '13',
    manipur: '14',
    mn: '14',
    mizoram: '15',
    mz: '15',
    tripura: '16',
    tr: '16',
    meghalaya: '17',
    ml: '17',
    assam: '18',
    as: '18',
    'west bengal': '19',
    wb: '19',
    jharkhand: '20',
    jh: '20',
    odisha: '21',
    orissa: '21',
    or: '21',
    od: '21',
    chhattisgarh: '22',
    cg: '22',
    'madhya pradesh': '23',
    mp: '23',
    gujarat: '24',
    gj: '24',
    maharashtra: '27',
    mh: '27',
    karnataka: '29',
    ka: '29',
    goa: '30',
    ga: '30',
    lakshadweep: '31',
    ld: '31',
    kerala: '32',
    kl: '32',
    'tamil nadu': '33',
    tn: '33',
    puducherry: '34',
    pondicherry: '34',
    py: '34',
    telangana: '36',
    ts: '36',
    tg: '36',
    'andhra pradesh': '37',
    ap: '37',
    ladakh: '38',
    la: '38',
};

export function normalizeStateCode(codeOrAlias, stateName = '') {
    const raw = String(codeOrAlias || '').trim();
    const digits = raw.replace(/\D/g, '');
    if (digits) {
        return digits.slice(0, 2).padStart(2, '0');
    }

    const alias = raw.toLowerCase();
    if (alias && STATE_MAP[alias]) {
        return STATE_MAP[alias];
    }

    const name = String(stateName || '').trim().toLowerCase();
    if (name && STATE_MAP[name]) {
        return STATE_MAP[name];
    }

    return '';
}

export function resolveSupplyType(companyCode, partyCode, companyStateName = '', partyStateName = '') {
    const company = normalizeStateCode(companyCode, companyStateName);
    const party = normalizeStateCode(partyCode, partyStateName);
    if (!company || !party) {
        return { supplyType: 'unknown', companyCode: company, partyCode: party };
    }
    return {
        supplyType: company === party ? 'intra' : 'inter',
        companyCode: company,
        partyCode: party,
    };
}

export function isZeroRatedClassification(classification) {
    const v = String(classification || 'taxable').toLowerCase().trim();
    return ['exempted', 'exempt', 'nil_rated', 'nil', 'nil-rated', 'non_gst', 'non-gst'].includes(v);
}

export function normalizeClassification(classification) {
    const v = String(classification || 'taxable').toLowerCase().trim();
    if (v === 'exempt') return 'exempted';
    if (v === 'nil' || v === 'nil-rated') return 'nil_rated';
    if (v === 'non-gst' || v === 'nongst') return 'non_gst';
    if (v === 'non_exempted') return 'taxable';
    return v || 'taxable';
}
