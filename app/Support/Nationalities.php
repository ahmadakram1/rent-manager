<?php

namespace App\Support;

class Nationalities
{
    /**
     * @return array<int, array{id: string, name: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (array $item) => [
            'id' => $item['name'],
            'name' => $item['name'],
            'label' => implode(' ', $item['aliases']),
        ], self::catalog());
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::catalog(), 'name');
    }

    public static function match(?string $value): string
    {
        $needle = self::normalize($value);
        if ($needle === '') {
            return '';
        }

        foreach (self::catalog() as $item) {
            foreach (array_merge([$item['name']], $item['aliases']) as $name) {
                if (self::normalize($name) === $needle) {
                    return $item['name'];
                }
            }
        }

        return '';
    }

    public static function findIn(string $text): string
    {
        $best = '';
        $bestLength = 0;

        foreach (self::catalog() as $item) {
            foreach ($item['aliases'] as $alias) {
                if (mb_strlen($alias) <= $bestLength) {
                    continue;
                }

                $pattern = '/(?<![A-Za-z])'.preg_quote($alias, '/').'(?![A-Za-z])/iu';
                if (preg_match($pattern, $text) === 1) {
                    $best = $item['name'];
                    $bestLength = mb_strlen($alias);
                }
            }
        }

        return $best;
    }

    public static function fromSection(string $section): string
    {
        if (preg_match('/Nationality\s+([A-Za-z][A-Za-z .\'-]{1,40})/u', $section, $match) === 1) {
            $matched = self::match(trim($match[1]));
            if ($matched !== '') {
                return $matched;
            }
        }

        if (preg_match('/Nationality\s+(.{0,80})/iu', $section, $match) === 1) {
            $found = self::findIn($match[1]);
            if ($found !== '') {
                return $found;
            }
        }

        return self::findIn($section);
    }

    /**
     * @return array<int, array{name: string, aliases: array<int, string>}>
     */
    private static function catalog(): array
    {
        return [
            ['name' => 'الإمارات', 'aliases' => ['United Arab Emirates', 'UAE', 'U.A.E.', 'Emirati']],
            ['name' => 'السعودية', 'aliases' => ['Saudi Arabia', 'Saudi', 'KSA']],
            ['name' => 'الكويت', 'aliases' => ['Kuwait', 'Kuwaiti']],
            ['name' => 'البحرين', 'aliases' => ['Bahrain', 'Bahraini']],
            ['name' => 'قطر', 'aliases' => ['Qatar', 'Qatari']],
            ['name' => 'عمان', 'aliases' => ['Oman', 'Omani']],
            ['name' => 'اليمن', 'aliases' => ['Yemen', 'Yemeni']],
            ['name' => 'الأردن', 'aliases' => ['Jordan', 'Jordanian']],
            ['name' => 'سوريا', 'aliases' => ['Syria', 'Syrian']],
            ['name' => 'لبنان', 'aliases' => ['Lebanon', 'Lebanese']],
            ['name' => 'فلسطين', 'aliases' => ['Palestine', 'Palestinian']],
            ['name' => 'العراق', 'aliases' => ['Iraq', 'Iraqi']],
            ['name' => 'مصر', 'aliases' => ['Egypt', 'Egyptian']],
            ['name' => 'السودان', 'aliases' => ['Sudan', 'Sudanese']],
            ['name' => 'جنوب السودان', 'aliases' => ['South Sudan']],
            ['name' => 'ليبيا', 'aliases' => ['Libya', 'Libyan']],
            ['name' => 'تونس', 'aliases' => ['Tunisia', 'Tunisian']],
            ['name' => 'الجزائر', 'aliases' => ['Algeria', 'Algerian']],
            ['name' => 'المغرب', 'aliases' => ['Morocco', 'Moroccan']],
            ['name' => 'موريتانيا', 'aliases' => ['Mauritania', 'Mauritanian']],
            ['name' => 'الهند', 'aliases' => ['India', 'Indian']],
            ['name' => 'باكستان', 'aliases' => ['Pakistan', 'Pakistani']],
            ['name' => 'بنغلاديش', 'aliases' => ['Bangladesh', 'Bangladeshi']],
            ['name' => 'نيبال', 'aliases' => ['Nepal', 'Nepalese', 'Nepali']],
            ['name' => 'سريلانكا', 'aliases' => ['Sri Lanka', 'Sri Lankan']],
            ['name' => 'المالديف', 'aliases' => ['Maldives', 'Maldivian']],
            ['name' => 'أفغانستان', 'aliases' => ['Afghanistan', 'Afghan']],
            ['name' => 'الفلبين', 'aliases' => ['Philippines', 'Philippine', 'Filipino']],
            ['name' => 'إندونيسيا', 'aliases' => ['Indonesia', 'Indonesian']],
            ['name' => 'ماليزيا', 'aliases' => ['Malaysia', 'Malaysian']],
            ['name' => 'سنغافورة', 'aliases' => ['Singapore', 'Singaporean']],
            ['name' => 'تايلاند', 'aliases' => ['Thailand', 'Thai']],
            ['name' => 'فيتنام', 'aliases' => ['Vietnam', 'Vietnamese']],
            ['name' => 'ميانمار', 'aliases' => ['Myanmar', 'Burma', 'Burmese']],
            ['name' => 'كمبوديا', 'aliases' => ['Cambodia', 'Cambodian']],
            ['name' => 'لاوس', 'aliases' => ['Laos', 'Lao']],
            ['name' => 'بروناي', 'aliases' => ['Brunei']],
            ['name' => 'الصين', 'aliases' => ['China', 'Chinese']],
            ['name' => 'هونغ كونغ', 'aliases' => ['Hong Kong']],
            ['name' => 'تايوان', 'aliases' => ['Taiwan', 'Taiwanese']],
            ['name' => 'اليابان', 'aliases' => ['Japan', 'Japanese']],
            ['name' => 'كوريا الجنوبية', 'aliases' => ['South Korea', 'Korea', 'Korean']],
            ['name' => 'كوريا الشمالية', 'aliases' => ['North Korea']],
            ['name' => 'منغوليا', 'aliases' => ['Mongolia', 'Mongolian']],
            ['name' => 'إيران', 'aliases' => ['Iran', 'Iranian']],
            ['name' => 'تركيا', 'aliases' => ['Turkey', 'Turkish', 'Turkiye']],
            ['name' => 'أذربيجان', 'aliases' => ['Azerbaijan', 'Azerbaijani']],
            ['name' => 'أرمينيا', 'aliases' => ['Armenia', 'Armenian']],
            ['name' => 'جورجيا', 'aliases' => ['Georgia', 'Georgian']],
            ['name' => 'كازاخستان', 'aliases' => ['Kazakhstan', 'Kazakh']],
            ['name' => 'أوزبكستان', 'aliases' => ['Uzbekistan', 'Uzbek']],
            ['name' => 'طاجيكستان', 'aliases' => ['Tajikistan', 'Tajik']],
            ['name' => 'تركمانستان', 'aliases' => ['Turkmenistan', 'Turkmen']],
            ['name' => 'قيرغيزستان', 'aliases' => ['Kyrgyzstan', 'Kyrgyz']],
            ['name' => 'إثيوبيا', 'aliases' => ['Ethiopia', 'Ethiopian']],
            ['name' => 'إريتريا', 'aliases' => ['Eritrea', 'Eritrean']],
            ['name' => 'كينيا', 'aliases' => ['Kenya', 'Kenyan']],
            ['name' => 'أوغندا', 'aliases' => ['Uganda', 'Ugandan']],
            ['name' => 'تنزانيا', 'aliases' => ['Tanzania', 'Tanzanian']],
            ['name' => 'رواندا', 'aliases' => ['Rwanda', 'Rwandan']],
            ['name' => 'بوروندي', 'aliases' => ['Burundi']],
            ['name' => 'نيجيريا', 'aliases' => ['Nigeria', 'Nigerian']],
            ['name' => 'غانا', 'aliases' => ['Ghana', 'Ghanaian']],
            ['name' => 'الصومال', 'aliases' => ['Somalia', 'Somali']],
            ['name' => 'جيبوتي', 'aliases' => ['Djibouti']],
            ['name' => 'جزر القمر', 'aliases' => ['Comoros', 'Comorian']],
            ['name' => 'جنوب أفريقيا', 'aliases' => ['South Africa', 'South African']],
            ['name' => 'زيمبابوي', 'aliases' => ['Zimbabwe', 'Zimbabwean']],
            ['name' => 'زامبيا', 'aliases' => ['Zambia', 'Zambian']],
            ['name' => 'موزمبيق', 'aliases' => ['Mozambique', 'Mozambican']],
            ['name' => 'مدغشقر', 'aliases' => ['Madagascar', 'Malagasy']],
            ['name' => 'موريشيوس', 'aliases' => ['Mauritius', 'Mauritian']],
            ['name' => 'سيشل', 'aliases' => ['Seychelles']],
            ['name' => 'أنغولا', 'aliases' => ['Angola', 'Angolan']],
            ['name' => 'ناميبيا', 'aliases' => ['Namibia', 'Namibian']],
            ['name' => 'بوتسوانا', 'aliases' => ['Botswana']],
            ['name' => 'ملاوي', 'aliases' => ['Malawi', 'Malawian']],
            ['name' => 'الكونغو', 'aliases' => ['Congo', 'Congolese']],
            ['name' => 'ساحل العاج', 'aliases' => ['Ivory Coast', "Cote d'Ivoire", 'Cote dIvoire']],
            ['name' => 'غينيا', 'aliases' => ['Guinea', 'Guinean']],
            ['name' => 'غينيا بيساو', 'aliases' => ['Guinea-Bissau', 'Guinea Bissau']],
            ['name' => 'غينيا الاستوائية', 'aliases' => ['Equatorial Guinea']],
            ['name' => 'سيراليون', 'aliases' => ['Sierra Leone']],
            ['name' => 'ليبيريا', 'aliases' => ['Liberia', 'Liberian']],
            ['name' => 'غامبيا', 'aliases' => ['Gambia', 'Gambian']],
            ['name' => 'السنغال', 'aliases' => ['Senegal', 'Senegalese']],
            ['name' => 'تشاد', 'aliases' => ['Chad', 'Chadian']],
            ['name' => 'النيجر', 'aliases' => ['Niger']],
            ['name' => 'مالي', 'aliases' => ['Mali', 'Malian']],
            ['name' => 'بوركينا فاسو', 'aliases' => ['Burkina Faso']],
            ['name' => 'بنين', 'aliases' => ['Benin', 'Beninese']],
            ['name' => 'توغو', 'aliases' => ['Togo', 'Togolese']],
            ['name' => 'الكاميرون', 'aliases' => ['Cameroon', 'Cameroonian']],
            ['name' => 'المملكة المتحدة', 'aliases' => ['United Kingdom', 'Great Britain', 'Britain', 'British', 'England', 'English', 'UK']],
            ['name' => 'أيرلندا', 'aliases' => ['Ireland', 'Irish']],
            ['name' => 'فرنسا', 'aliases' => ['France', 'French']],
            ['name' => 'ألمانيا', 'aliases' => ['Germany', 'German']],
            ['name' => 'إيطاليا', 'aliases' => ['Italy', 'Italian']],
            ['name' => 'إسبانيا', 'aliases' => ['Spain', 'Spanish']],
            ['name' => 'البرتغال', 'aliases' => ['Portugal', 'Portuguese']],
            ['name' => 'هولندا', 'aliases' => ['Netherlands', 'Holland', 'Dutch']],
            ['name' => 'بلجيكا', 'aliases' => ['Belgium', 'Belgian']],
            ['name' => 'سويسرا', 'aliases' => ['Switzerland', 'Swiss']],
            ['name' => 'النمسا', 'aliases' => ['Austria', 'Austrian']],
            ['name' => 'السويد', 'aliases' => ['Sweden', 'Swedish']],
            ['name' => 'النرويج', 'aliases' => ['Norway', 'Norwegian']],
            ['name' => 'الدنمارك', 'aliases' => ['Denmark', 'Danish']],
            ['name' => 'فنلندا', 'aliases' => ['Finland', 'Finnish']],
            ['name' => 'بولندا', 'aliases' => ['Poland', 'Polish']],
            ['name' => 'رومانيا', 'aliases' => ['Romania', 'Romanian']],
            ['name' => 'اليونان', 'aliases' => ['Greece', 'Greek']],
            ['name' => 'قبرص', 'aliases' => ['Cyprus', 'Cypriot']],
            ['name' => 'روسيا', 'aliases' => ['Russia', 'Russian']],
            ['name' => 'أوكرانيا', 'aliases' => ['Ukraine', 'Ukrainian']],
            ['name' => 'التشيك', 'aliases' => ['Czech Republic', 'Czechia', 'Czech']],
            ['name' => 'سلوفاكيا', 'aliases' => ['Slovakia', 'Slovak']],
            ['name' => 'المجر', 'aliases' => ['Hungary', 'Hungarian']],
            ['name' => 'صربيا', 'aliases' => ['Serbia', 'Serbian']],
            ['name' => 'كرواتيا', 'aliases' => ['Croatia', 'Croatian']],
            ['name' => 'البوسنة والهرسك', 'aliases' => ['Bosnia and Herzegovina', 'Bosnia', 'Bosnian']],
            ['name' => 'بلغاريا', 'aliases' => ['Bulgaria', 'Bulgarian']],
            ['name' => 'ألبانيا', 'aliases' => ['Albania', 'Albanian']],
            ['name' => 'كوسوفو', 'aliases' => ['Kosovo', 'Kosovar']],
            ['name' => 'الولايات المتحدة', 'aliases' => ['United States of America', 'United States', 'USA', 'American']],
            ['name' => 'كندا', 'aliases' => ['Canada', 'Canadian']],
            ['name' => 'المكسيك', 'aliases' => ['Mexico', 'Mexican']],
            ['name' => 'البرازيل', 'aliases' => ['Brazil', 'Brazilian']],
            ['name' => 'الأرجنتين', 'aliases' => ['Argentina', 'Argentine', 'Argentinian']],
            ['name' => 'كولومبيا', 'aliases' => ['Colombia', 'Colombian']],
            ['name' => 'فنزويلا', 'aliases' => ['Venezuela', 'Venezuelan']],
            ['name' => 'أستراليا', 'aliases' => ['Australia', 'Australian']],
            ['name' => 'نيوزيلندا', 'aliases' => ['New Zealand']],
        ];
    }

    private static function normalize(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace(['أ', 'إ', 'آ', 'ى', 'ة', 'ـ'], ['ا', 'ا', 'ا', 'ي', 'ه', ''], $value);
        $value = preg_replace('/[\x{064B}-\x{0652}\.\'’`-]/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
