(() => {
    // Major Country List (ISO2, Dial Code, Name)
    const COUNTRIES = [
        ['AF','+93','Afghanistan'],['AL','+355','Albania'],['DZ','+213','Algeria'],['AD','+376','Andorra'],
        ['AO','+244','Angola'],['AG','+1268','Antigua and Barbuda'],['AR','+54','Argentina'],['AM','+374','Armenia'],
        ['AU','+61','Australia'],['AT','+43','Austria'],['AZ','+994','Azerbaijan'],['BS','+1242','Bahamas'],
        ['BH','+973','Bahrain'],['BD','+880','Bangladesh'],['BB','+1246','Barbados'],['BY','+375','Belarus'],
        ['BE','+32','Belgium'],['BZ','+501','Belize'],['BJ','+229','Benin'],['BT','+975','Bhutan'],
        ['BO','+591','Bolivia'],['BA','+387','Bosnia and Herzegovina'],['BW','+267','Botswana'],['BR','+55','Brazil'],
        ['BN','+673','Brunei'],['BG','+359','Bulgaria'],['BF','+226','Burkina Faso'],['BI','+257','Burundi'],
        ['CV','+238','Cabo Verde'],['KH','+855','Cambodia'],['CM','+237','Cameroon'],['CA','+1','Canada'],
        ['CF','+236','Central African Republic'],['TD','+235','Chad'],['CL','+56','Chile'],['CN','+86','China'],
        ['CO','+57','Colombia'],['KM','+269','Comoros'],['CG','+242','Congo'],['CD','+243','Congo (DRC)'],
        ['CR','+506','Costa Rica'],['CI','+225','Cote dIvoire'],['HR','+385','Croatia'],['CU','+53','Cuba'],
        ['CY','+357','Cyprus'],['CZ','+420','Czechia'],['DK','+45','Denmark'],['DJ','+253','Djibouti'],
        ['DM','+1767','Dominica'],['DO','+1809','Dominican Republic'],['EC','+593','Ecuador'],['EG','+20','Egypt'],
        ['SV','+503','El Salvador'],['GQ','+240','Equatorial Guinea'],['ER','+291','Eritrea'],['EE','+372','Estonia'],
        ['SZ','+268','Eswatini'],['ET','+251','Ethiopia'],['FJ','+679','Fiji'],['FI','+358','Finland'],
        ['FR','+33','France'],['GA','+241','Gabon'],['GM','+220','Gambia'],['GE','+995','Georgia'],
        ['DE','+49','Germany'],['GH','+233','Ghana'],['GR','+30','Greece'],['GD','+1473','Grenada'],
        ['GT','+502','Guatemala'],['GN','+224','Guinea'],['GW','+245','Guinea-Bissau'],['GY','+592','Guyana'],
        ['HT','+509','Haiti'],['HN','+504','Honduras'],['HK','+852','Hong Kong'],['HU','+36','Hungary'],
        ['IS','+354','Iceland'],['IN','+91','India'],['ID','+62','Indonesia'],['IR','+98','Iran'],
        ['IQ','+964','Iraq'],['IE','+353','Ireland'],['IL','+972','Israel'],['IT','+39','Italy'],
        ['JM','+1876','Jamaica'],['JP','+81','Japan'],['JO','+962','Jordan'],['KZ','+7','Kazakhstan'],
        ['KE','+254','Kenya'],['KI','+686','Kiribati'],['KP','+850','Korea (North)'],['KR','+82','Korea (South)'],
        ['KW','+965','Kuwait'],['KG','+996','Kyrgyzstan'],['LA','+856','Laos'],['LV','+371','Latvia'],
        ['LB','+961','Lebanon'],['LS','+266','Lesotho'],['LR','+231','Liberia'],['LY','+218','Libya'],
        ['LI','+423','Liechtenstein'],['LT','+370','Lithuania'],['LU','+352','Luxembourg'],['MO','+853','Macao'],
        ['MG','+261','Madagascar'],['MW','+265','Malawi'],['MY','+60','Malaysia'],['MV','+960','Maldives'],
        ['ML','+223','Mali'],['MT','+356','Malta'],['MH','+692','Marshall Islands'],['MR','+222','Mauritania'],
        ['MU','+230','Mauritius'],['MX','+52','Mexico'],['FM','+691','Micronesia'],['MD','+373','Moldova'],
        ['MC','+377','Monaco'],['MN','+976','Mongolia'],['ME','+382','Montenegro'],['MA','+212','Morocco'],
        ['MZ','+258','Mozambique'],['MM','+95','Myanmar'],['NA','+264','Namibia'],['NR','+674','Nauru'],
        ['NP','+977','Nepal'],['NL','+31','Netherlands'],['NZ','+64','New Zealand'],['NI','+505','Nicaragua'],
        ['NE','+227','Niger'],['NG','+234','Nigeria'],['MK','+389','North Macedonia'],['NO','+47','Norway'],
        ['OM','+968','Oman'],['PK','+92','Pakistan'],['PW','+680','Palau'],['PS','+970','Palestine'],
        ['PA','+507','Panama'],['PG','+675','Papua New Guinea'],['PY','+595','Paraguay'],['PE','+51','Peru'],
        ['PH','+63','Philippines'],['PL','+48','Poland'],['PT','+351','Portugal'],['QA','+974','Qatar'],
        ['RO','+40','Romania'],['RU','+7','Russia'],['RW','+250','Rwanda'],['KN','+1869','Saint Kitts and Nevis'],
        ['LC','+1758','Saint Lucia'],['VC','+1784','Saint Vincent and the Grenadines'],['WS','+685','Samoa'],
        ['SM','+378','San Marino'],['ST','+239','Sao Tome and Principe'],['SA','+966','Saudi Arabia'],
        ['SN','+221','Senegal'],['RS','+381','Serbia'],['SC','+248','Seychelles'],['SL','+232','Sierra Leone'],
        ['SG','+65','Singapore'],['SK','+421','Slovakia'],['SI','+386','Slovenia'],['SB','+677','Solomon Islands'],
        ['SO','+252','Somalia'],['ZA','+27','South Africa'],['SS','+211','South Sudan'],['ES','+34','Spain'],
        ['LK','+94','Sri Lanka'],['SD','+249','Sudan'],['SR','+597','Suriname'],['SE','+46','Sweden'],
        ['CH','+41','Switzerland'],['SY','+963','Syria'],['TW','+886','Taiwan'],['TJ','+992','Tajikistan'],
        ['TZ','+255','Tanzania'],['TH','+66','Thailand'],['TL','+670','Timor-Leste'],['TG','+228','Togo'],
        ['TO','+676','Tonga'],['TT','+1868','Trinidad and Tobago'],['TN','+216','Tunisia'],['TR','+90','Turkey'],
        ['TM','+993','Turkmenistan'],['TV','+688','Tuvalu'],['UG','+256','Uganda'],['UA','+380','Ukraine'],
        ['AE','+971','United Arab Emirates'],['GB','+44','United Kingdom'],['US','+1','United States'],
        ['UY','+598','Uruguay'],['UZ','+998','Uzbekistan'],['VU','+678','Vanuatu'],['VA','+379','Vatican City'],
        ['VE','+58','Venezuela'],['VN','+84','Vietnam'],['YE','+967','Yemen'],['ZM','+260','Zambia'],
        ['ZW','+263','Zimbabwe']
    ];

    const SORTED_BY_DIAL = [...COUNTRIES].sort((a, b) => b[1].length - a[1].length);

    function createFlagIcon(iso2) {
        const span = document.createElement('span');
        span.className = 'iconify shrink-0 text-base rounded-[2px]';
        span.setAttribute('data-icon', 'flag:' + iso2.toLowerCase() + '-4x3');
        span.setAttribute('aria-hidden', 'true');
        return span;
    }

    function parsePhone(rawValue) {
        const cleaned = String(rawValue || '').replace(/[\s().-]+/g, '');
        if (cleaned.startsWith('+')) {
            for (const c of SORTED_BY_DIAL) {
                if (cleaned.startsWith(c[1])) {
                    return { country: c, local: cleaned.slice(c[1].length) };
                }
            }
        }
        const defaultCountry = COUNTRIES.find(c => c[0] === 'PK') || COUNTRIES[0];
        return { country: defaultCountry, local: cleaned.replace(/^\+/, '') };
    }

    function initPhonePicker(root) {
        const hiddenInput = root.querySelector('[data-phone-hidden]');
        const toggleBtn = root.querySelector('[data-phone-toggle]');
        const flagWrap = root.querySelector('[data-phone-flag]');
        const codeLabel = root.querySelector('[data-phone-code]');
        const localInput = root.querySelector('[data-phone-local]');
        const panel = root.querySelector('[data-phone-panel]');
        const searchInput = root.querySelector('[data-phone-search]');
        const listEl = root.querySelector('[data-phone-list]');
        if (!hiddenInput || !toggleBtn || !localInput || !panel || !searchInput || !listEl) return;

        let selected = COUNTRIES.find(c => c[0] === 'PK') || COUNTRIES[0];

        function syncHidden() {
            const digits = localInput.value.replace(/[^0-9]/g, '').replace(/^0+/, '');
            hiddenInput.value = digits ? (selected[1] + digits) : '';
        }

        function setCountry(country) {
            selected = country;
            flagWrap.replaceChildren(createFlagIcon(country[0]));
            codeLabel.textContent = country[1];
            syncHidden();
        }

        function renderList(filter) {
            const q = String(filter || '').trim().toLowerCase();
            const matches = q
                ? COUNTRIES.filter(c => c[2].toLowerCase().includes(q) || c[1].includes(q) || c[0].toLowerCase().includes(q))
                : COUNTRIES;
            const frag = document.createDocumentFragment();
            if (!matches.length) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-xs text-slate-400';
                empty.textContent = 'No matching country';
                frag.appendChild(empty);
            } else {
                for (const c of matches) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full flex items-center gap-2.5 px-3 py-2 text-left text-xs hover:bg-slate-50 transition-colors cursor-pointer'
                        + (c[0] === selected[0] ? ' bg-blue-50/70 font-semibold text-[#0066cc]' : ' text-slate-700');
                    const codeSpan = document.createElement('span');
                    codeSpan.className = 'font-mono text-slate-500 w-11 shrink-0';
                    codeSpan.textContent = c[1];
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'truncate';
                    nameSpan.textContent = c[2];
                    btn.append(createFlagIcon(c[0]), codeSpan, nameSpan);
                    btn.addEventListener('click', () => {
                        setCountry(c);
                        closePanel();
                        localInput.focus();
                    });
                    frag.appendChild(btn);
                }
            }
            listEl.replaceChildren(frag);
        }

        function openPanel() {
            if (toggleBtn.disabled) return;
            panel.classList.remove('hidden');
            searchInput.value = '';
            renderList('');
            setTimeout(() => searchInput.focus(), 10);
        }

        function closePanel() {
            panel.classList.add('hidden');
        }

        function setEditable(enabled) {
            toggleBtn.disabled = !enabled;
            localInput.readOnly = !enabled;
            toggleBtn.classList.toggle('cursor-not-allowed', !enabled);
            toggleBtn.classList.toggle('cursor-pointer', enabled);
            toggleBtn.classList.toggle('bg-[#fafafc]/60', !enabled);
            toggleBtn.classList.toggle('bg-white', enabled);
            localInput.classList.toggle('cursor-not-allowed', !enabled);
            localInput.classList.toggle('cursor-text', enabled);
            localInput.classList.toggle('bg-[#fafafc]/60', !enabled);
            localInput.classList.toggle('bg-white', enabled);
            if (!enabled) closePanel();
        }

        function resetTo(rawValue) {
            const parsed = parsePhone(rawValue);
            selected = parsed.country;
            localInput.value = parsed.local;
            setCountry(parsed.country);
        }

        toggleBtn.addEventListener('click', () => {
            if (panel.classList.contains('hidden')) openPanel();
            else closePanel();
        });
        searchInput.addEventListener('input', () => renderList(searchInput.value));
        localInput.addEventListener('input', syncHidden);
        document.addEventListener('click', (e) => {
            if (!root.contains(e.target)) closePanel();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closePanel();
        });

        resetTo(hiddenInput.value);
        setEditable(root.dataset.initialEditable === 'true');

        root.phonePicker = { setEditable, resetTo, syncHidden };
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-phone-picker]').forEach(initPhonePicker);
    });
})();
