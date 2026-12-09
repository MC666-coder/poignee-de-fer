<?php
// Indicatifs téléphoniques de tous les pays, pour les formulaires (numéro WhatsApp du client).
// [code ISO du pays, indicatif sans le +, nom en français]. Le drapeau est calculé à partir du code ISO.

const PAYS = [
    ['AF','93','Afghanistan'], ['ZA','27','Afrique du Sud'], ['AL','355','Albanie'], ['DZ','213','Algérie'], ['DE','49','Allemagne'],
    ['AD','376','Andorre'], ['AO','244','Angola'], ['AG','1','Antigua-et-Barbuda'], ['SA','966','Arabie saoudite'], ['AR','54','Argentine'],
    ['AM','374','Arménie'], ['AU','61','Australie'], ['AT','43','Autriche'], ['AZ','994','Azerbaïdjan'], ['BS','1','Bahamas'],
    ['BH','973','Bahreïn'], ['BD','880','Bangladesh'], ['BB','1','Barbade'], ['BE','32','Belgique'], ['BZ','501','Belize'],
    ['BJ','229','Bénin'], ['BT','975','Bhoutan'], ['BY','375','Biélorussie'], ['MM','95','Birmanie'], ['BO','591','Bolivie'],
    ['BA','387','Bosnie-Herzégovine'], ['BW','267','Botswana'], ['BR','55','Brésil'], ['BN','673','Brunei'], ['BG','359','Bulgarie'],
    ['BF','226','Burkina Faso'], ['BI','257','Burundi'], ['KH','855','Cambodge'], ['CM','237','Cameroun'], ['CA','1','Canada'],
    ['CV','238','Cap-Vert'], ['CF','236','Centrafrique'], ['CL','56','Chili'], ['CN','86','Chine'], ['CY','357','Chypre'],
    ['CO','57','Colombie'], ['KM','269','Comores'], ['CG','242','Congo-Brazzaville'], ['CD','243','Congo-Kinshasa (RDC)'], ['KP','850','Corée du Nord'],
    ['KR','82','Corée du Sud'], ['CR','506','Costa Rica'], ['CI','225',"Côte d'Ivoire"], ['HR','385','Croatie'], ['CU','53','Cuba'],
    ['DK','45','Danemark'], ['DJ','253','Djibouti'], ['DM','1','Dominique'], ['EG','20','Égypte'], ['AE','971','Émirats arabes unis'],
    ['EC','593','Équateur'], ['ER','291','Érythrée'], ['ES','34','Espagne'], ['EE','372','Estonie'], ['SZ','268','Eswatini'],
    ['US','1','États-Unis'], ['ET','251','Éthiopie'], ['FJ','679','Fidji'], ['FI','358','Finlande'], ['FR','33','France'],
    ['GA','241','Gabon'], ['GM','220','Gambie'], ['GE','995','Géorgie'], ['GH','233','Ghana'], ['GR','30','Grèce'],
    ['GD','1','Grenade'], ['GP','590','Guadeloupe'], ['GT','502','Guatemala'], ['GN','224','Guinée'], ['GQ','240','Guinée équatoriale'],
    ['GW','245','Guinée-Bissau'], ['GY','592','Guyana'], ['GF','594','Guyane'], ['HT','509','Haïti'], ['HN','504','Honduras'],
    ['HK','852','Hong Kong'], ['HU','36','Hongrie'], ['IN','91','Inde'], ['ID','62','Indonésie'], ['IQ','964','Irak'],
    ['IR','98','Iran'], ['IE','353','Irlande'], ['IS','354','Islande'], ['IL','972','Israël'], ['IT','39','Italie'],
    ['JM','1','Jamaïque'], ['JP','81','Japon'], ['JO','962','Jordanie'], ['KZ','7','Kazakhstan'], ['KE','254','Kenya'],
    ['KG','996','Kirghizistan'], ['KI','686','Kiribati'], ['XK','383','Kosovo'], ['KW','965','Koweït'], ['LA','856','Laos'],
    ['LS','266','Lesotho'], ['LV','371','Lettonie'], ['LB','961','Liban'], ['LR','231','Liberia'], ['LY','218','Libye'],
    ['LI','423','Liechtenstein'], ['LT','370','Lituanie'], ['LU','352','Luxembourg'], ['MO','853','Macao'], ['MK','389','Macédoine du Nord'],
    ['MG','261','Madagascar'], ['MY','60','Malaisie'], ['MW','265','Malawi'], ['MV','960','Maldives'], ['ML','223','Mali'],
    ['MT','356','Malte'], ['MA','212','Maroc'], ['MQ','596','Martinique'], ['MU','230','Maurice'], ['MR','222','Mauritanie'],
    ['YT','262','Mayotte'], ['MX','52','Mexique'], ['FM','691','Micronésie'], ['MD','373','Moldavie'], ['MC','377','Monaco'],
    ['MN','976','Mongolie'], ['ME','382','Monténégro'], ['MZ','258','Mozambique'], ['NA','264','Namibie'], ['NR','674','Nauru'],
    ['NP','977','Népal'], ['NI','505','Nicaragua'], ['NE','227','Niger'], ['NG','234','Nigeria'], ['NO','47','Norvège'],
    ['NC','687','Nouvelle-Calédonie'], ['NZ','64','Nouvelle-Zélande'], ['OM','968','Oman'], ['UG','256','Ouganda'], ['UZ','998','Ouzbékistan'],
    ['PK','92','Pakistan'], ['PW','680','Palaos'], ['PS','970','Palestine'], ['PA','507','Panama'], ['PG','675','Papouasie-Nouvelle-Guinée'],
    ['PY','595','Paraguay'], ['NL','31','Pays-Bas'], ['PE','51','Pérou'], ['PH','63','Philippines'], ['PL','48','Pologne'],
    ['PF','689','Polynésie française'], ['PR','1','Porto Rico'], ['PT','351','Portugal'], ['QA','974','Qatar'], ['DO','1','République dominicaine'],
    ['CZ','420','Tchéquie'], ['RE','262','La Réunion'], ['RO','40','Roumanie'], ['GB','44','Royaume-Uni'], ['RU','7','Russie'],
    ['RW','250','Rwanda'], ['KN','1','Saint-Christophe-et-Niévès'], ['LC','1','Sainte-Lucie'], ['SM','378','Saint-Marin'], ['PM','508','Saint-Pierre-et-Miquelon'],
    ['VC','1','Saint-Vincent-et-les-Grenadines'], ['SB','677','Salomon'], ['SV','503','Salvador'], ['WS','685','Samoa'], ['ST','239','Sao Tomé-et-Principe'],
    ['SN','221','Sénégal'], ['RS','381','Serbie'], ['SC','248','Seychelles'], ['SL','232','Sierra Leone'], ['SG','65','Singapour'],
    ['SK','421','Slovaquie'], ['SI','386','Slovénie'], ['SO','252','Somalie'], ['SD','249','Soudan'], ['SS','211','Soudan du Sud'],
    ['LK','94','Sri Lanka'], ['SE','46','Suède'], ['CH','41','Suisse'], ['SR','597','Suriname'], ['SY','963','Syrie'],
    ['TJ','992','Tadjikistan'], ['TW','886','Taïwan'], ['TZ','255','Tanzanie'], ['TD','235','Tchad'], ['TH','66','Thaïlande'],
    ['TL','670','Timor oriental'], ['TG','228','Togo'], ['TO','676','Tonga'], ['TT','1','Trinité-et-Tobago'], ['TN','216','Tunisie'],
    ['TM','993','Turkménistan'], ['TR','90','Turquie'], ['TV','688','Tuvalu'], ['UA','380','Ukraine'], ['UY','598','Uruguay'],
    ['VU','678','Vanuatu'], ['VA','379','Vatican'], ['VE','58','Venezuela'], ['VN','84','Viêt Nam'], ['WF','681','Wallis-et-Futuna'],
    ['YE','967','Yémen'], ['ZM','260','Zambie'], ['ZW','263','Zimbabwe'],
];

// Affichés en haut de la liste : les clients les plus probables (Gabon, voisins, diaspora)
const PAYS_FREQUENTS = ['GA', 'FR', 'CM', 'CG', 'GQ', 'CD', 'CI', 'SN', 'BE', 'CH', 'CA', 'US', 'GB', 'MA'];

// Pays où le 0 au début du numéro fait partie du numéro (on ne l'enlève pas).
// Partout ailleurs, « 0 6 12 34 56 78 » tapé après l'indicatif devient « 6 12 34 56 78 ».
const INDICATIFS_GARDENT_ZERO = ['39', '378', '379', '241', '225', '242', '229'];

// Indicatif => « +241 Gabon » (un seul nom par indicatif : le premier pays fréquent, sinon le premier de la liste)
define('INDICATIFS', (function () {
    $l = [];
    foreach (PAYS_FREQUENTS as $iso) foreach (PAYS as [$i, $c, $n]) if ($i === $iso && !isset($l[$c])) $l[$c] = '+' . $c . ' ' . $n;
    foreach (PAYS as [$i, $c, $n]) if (!isset($l[$c])) $l[$c] = '+' . $c . ' ' . $n;
    return $l;
})());

// Le menu envoie le code du pays (« CA », « US »…) pour retrouver le bon pays quand plusieurs partagent un indicatif (+1).
// Renvoie l'indicatif (« 1 ») ; un indicatif déjà numérique (« 241 ») est renvoyé tel quel.
function indicatif_de(string $choix): string {
    if (preg_match('/^[A-Z]{2}$/', $choix)) foreach (PAYS as [$i, $c]) if ($i === $choix) return $c;
    return $choix;
}

// Drapeau emoji à partir du code ISO (GA -> 🇬🇦)
function drapeau(string $iso): string {
    return mb_chr(0x1F1E6 + ord($iso[0]) - 65) . mb_chr(0x1F1E6 + ord($iso[1]) - 65);
}

// Les <option> du menu des indicatifs : pays fréquents en haut, puis tous les pays de A à Z.
// $choisi : pays (« CA ») ou indicatif (« 241 ») à présélectionner ; une seule option est cochée.
function options_indicatifs(string $choisi): string {
    $par = [];
    foreach (PAYS as $p) $par[$p[0]] = $p;
    $coche = false;
    $opt = function (array $p) use ($choisi, &$coche): string {
        [$iso, $c, $n] = $p;
        $sel = !$coche && ($iso === $choisi || $c === $choisi);
        if ($sel) $coche = true;
        return '<option value="' . $iso . '"' . ($sel ? ' selected' : '') . '>' . drapeau($iso) . ' +' . $c . ' ' . htmlspecialchars($n, ENT_QUOTES) . '</option>';
    };
    $h = '<optgroup label="Les plus courants">';
    foreach (PAYS_FREQUENTS as $iso) $h .= $opt($par[$iso]);
    $h .= '</optgroup><optgroup label="Tous les pays">';
    $tous = PAYS;
    $col = class_exists('Collator') ? new Collator('fr_FR') : null;
    usort($tous, fn($a, $b) => $col ? $col->compare($a[2], $b[2]) : strcmp(iconv('UTF-8', 'ASCII//TRANSLIT', $a[2]), iconv('UTF-8', 'ASCII//TRANSLIT', $b[2])));
    foreach ($tous as $p) $h .= $opt($p);
    return $h . '</optgroup>';
}
