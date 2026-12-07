<?php
/**
 * Canonical catalog of 20 major trade languages + crisp inline vector SVG flags.
 *
 * Zero external HTTP requests, zero broken emoji flags on Windows 10/11 desktops.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class Languages {

	/**
	 * Return full language catalog keyed by short URL code.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function catalog(): array {
		$zhMap = array(
			'en' => '英语', 'fr' => '法语', 'es' => '西班牙语', 'ru' => '俄语', 'ar' => '阿拉伯语',
			'pt' => '葡萄牙语', 'de' => '德语', 'it' => '意大利语', 'nl' => '荷兰语', 'pl' => '波兰语',
			'tr' => '土耳其语', 'ja' => '日语', 'ko' => '韩语', 'zh' => '简体中文', 'vi' => '越南语',
			'th' => '泰语', 'id' => '印尼语', 'he' => '希伯来语', 'fa' => '波斯语', 'sv' => '瑞典语',
		);
		$list = array(
			'en' => array(
				'code'    => 'en',
				'upper'   => 'EN',
				'locale'  => 'en_US',
				'href'    => 'en',
				'name_en' => 'English',
				'native'  => 'English',
				'rtl'     => false,
				'trp_col' => 'en_us',
			),
			'fr' => array(
				'code'    => 'fr',
				'upper'   => 'FR',
				'locale'  => 'fr_FR',
				'href'    => 'fr',
				'name_en' => 'French',
				'native'  => 'Français',
				'rtl'     => false,
				'trp_col' => 'fr_fr',
			),
			'es' => array(
				'code'    => 'es',
				'upper'   => 'ES',
				'locale'  => 'es_ES',
				'href'    => 'es',
				'name_en' => 'Spanish',
				'native'  => 'Español',
				'rtl'     => false,
				'trp_col' => 'es_es',
			),
			'ru' => array(
				'code'    => 'ru',
				'upper'   => 'RU',
				'locale'  => 'ru_RU',
				'href'    => 'ru',
				'name_en' => 'Russian',
				'native'  => 'Русский',
				'rtl'     => false,
				'trp_col' => 'ru_ru',
			),
			'ar' => array(
				'code'    => 'ar',
				'upper'   => 'AR',
				'locale'  => 'ar',
				'href'    => 'ar',
				'name_en' => 'Arabic',
				'native'  => 'العربية',
				'rtl'     => true,
				'trp_col' => 'ar',
			),
			'pt' => array(
				'code'    => 'pt',
				'upper'   => 'PT',
				'locale'  => 'pt_PT',
				'href'    => 'pt',
				'name_en' => 'Portuguese',
				'native'  => 'Português',
				'rtl'     => false,
				'trp_col' => 'pt_pt',
			),
			'de' => array(
				'code'    => 'de',
				'upper'   => 'DE',
				'locale'  => 'de_DE',
				'href'    => 'de',
				'name_en' => 'German',
				'native'  => 'Deutsch',
				'rtl'     => false,
				'trp_col' => 'de_de',
			),
			'it' => array(
				'code'    => 'it',
				'upper'   => 'IT',
				'locale'  => 'it_IT',
				'href'    => 'it',
				'name_en' => 'Italian',
				'native'  => 'Italiano',
				'rtl'     => false,
				'trp_col' => 'it_it',
			),
			'nl' => array(
				'code'    => 'nl',
				'upper'   => 'NL',
				'locale'  => 'nl_NL',
				'href'    => 'nl',
				'name_en' => 'Dutch',
				'native'  => 'Nederlands',
				'rtl'     => false,
				'trp_col' => 'nl_nl',
			),
			'pl' => array(
				'code'    => 'pl',
				'upper'   => 'PL',
				'locale'  => 'pl_PL',
				'href'    => 'pl',
				'name_en' => 'Polish',
				'native'  => 'Polski',
				'rtl'     => false,
				'trp_col' => 'pl_pl',
			),
			'tr' => array(
				'code'    => 'tr',
				'upper'   => 'TR',
				'locale'  => 'tr_TR',
				'href'    => 'tr',
				'name_en' => 'Turkish',
				'native'  => 'Türkçe',
				'rtl'     => false,
				'trp_col' => 'tr_tr',
			),
			'ja' => array(
				'code'    => 'ja',
				'upper'   => 'JA',
				'locale'  => 'ja',
				'href'    => 'ja',
				'name_en' => 'Japanese',
				'native'  => '日本語',
				'rtl'     => false,
				'trp_col' => 'ja',
			),
			'ko' => array(
				'code'    => 'ko',
				'upper'   => 'KO',
				'locale'  => 'ko_KR',
				'href'    => 'ko',
				'name_en' => 'Korean',
				'native'  => '한국어',
				'rtl'     => false,
				'trp_col' => 'ko_kr',
			),
			'zh' => array(
				'code'    => 'zh',
				'upper'   => 'ZH',
				'locale'  => 'zh_CN',
				'href'    => 'zh-hans',
				'name_en' => 'Chinese (Simplified)',
				'native'  => '简体中文',
				'rtl'     => false,
				'trp_col' => 'zh_cn',
			),
			'vi' => array(
				'code'    => 'vi',
				'upper'   => 'VI',
				'locale'  => 'vi',
				'href'    => 'vi',
				'name_en' => 'Vietnamese',
				'native'  => 'Tiếng Việt',
				'rtl'     => false,
				'trp_col' => 'vi',
			),
			'th' => array(
				'code'    => 'th',
				'upper'   => 'TH',
				'locale'  => 'th',
				'href'    => 'th',
				'name_en' => 'Thai',
				'native'  => 'ไทย',
				'rtl'     => false,
				'trp_col' => 'th',
			),
			'id' => array(
				'code'    => 'id',
				'upper'   => 'ID',
				'locale'  => 'id_ID',
				'href'    => 'id',
				'name_en' => 'Indonesian',
				'native'  => 'Bahasa Indonesia',
				'rtl'     => false,
				'trp_col' => 'id_id',
			),
			'he' => array(
				'code'    => 'he',
				'upper'   => 'HE',
				'locale'  => 'he_IL',
				'href'    => 'he',
				'name_en' => 'Hebrew',
				'native'  => 'עברית',
				'rtl'     => true,
				'trp_col' => 'he_il',
			),
			'fa' => array(
				'code'    => 'fa',
				'upper'   => 'FA',
				'locale'  => 'fa_IR',
				'href'    => 'fa',
				'name_en' => 'Persian',
				'native'  => 'فارسی',
				'rtl'     => true,
				'trp_col' => 'fa_ir',
			),
			'sv' => array(
				'code'    => 'sv',
				'upper'   => 'SV',
				'locale'  => 'sv_SE',
				'href'    => 'sv',
				'name_en' => 'Swedish',
				'native'  => 'Svenska',
				'rtl'     => false,
				'trp_col' => 'sv_se',
			),
		);
		foreach ( $list as $k => &$v ) {
			$v['name_zh'] = $zhMap[ $k ] ?? $v['name_en'];
		}
		unset( $v );
		return $list;
	}

	/**
	 * Get metadata for one language code.
	 *
	 * @param string $code Short language code.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $code ): ?array {
		$all  = self::catalog();
		$code = strtolower( trim( $code ) );
		return $all[ $code ] ?? null;
	}

	/**
	 * Whether a language code is RTL.
	 */
	public static function isRtl( string $code ): bool {
		$info = self::get( $code );
		return ! empty( $info['rtl'] );
	}

	/**
	 * Crisp, rounded-corner 24x16 inline SVG flag matching the reference E-site header design.
	 */
	public static function flagSvg( string $code ): string {
		$code = strtolower( trim( $code ) );
		switch ( $code ) {
			case 'en': // US flag (clean 7-stripe + canton)
				$inner = '<rect width="24" height="16" fill="#B22234"/>'
					. '<path d="M0,2.3h24M0,6.9h24M0,11.5h24" stroke="#FFF" stroke-width="2.2"/>'
					. '<rect width="10.5" height="8.8" fill="#3C3B6E"/>'
					. '<g fill="#FFF"><circle cx="2.2" cy="2.2" r=".75"/><circle cx="5.2" cy="2.2" r=".75"/><circle cx="8.2" cy="2.2" r=".75"/><circle cx="3.7" cy="4.4" r=".75"/><circle cx="6.7" cy="4.4" r=".75"/><circle cx="2.2" cy="6.6" r=".75"/><circle cx="5.2" cy="6.6" r=".75"/><circle cx="8.2" cy="6.6" r=".75"/></g>';
				break;
			case 'fr': // France
				$inner = '<rect width="8" height="16" fill="#002395"/><rect x="8" width="8" height="16" fill="#FFF"/><rect x="16" width="8" height="16" fill="#ED2939"/>';
				break;
			case 'es': // Spain
				$inner = '<rect width="24" height="16" fill="#AA151B"/><rect y="4" width="24" height="8" fill="#F1BF00"/><rect x="5" y="6.2" width="2.6" height="3.6" rx=".6" fill="#AA151B"/>';
				break;
			case 'ru': // Russia
				$inner = '<rect width="24" height="5.34" fill="#FFF"/><rect y="5.33" width="24" height="5.34" fill="#0039A6"/><rect y="10.66" width="24" height="5.34" fill="#D52B1E"/>';
				break;
			case 'ar': // Saudi Arabia / Arabic green + white emblem & sword
				$inner = '<rect width="24" height="16" fill="#165D31"/>'
					. '<rect x="5" y="5.2" width="14" height="2.2" rx="1" fill="#FFF" opacity=".92"/>'
					. '<path d="M6.5,10.8h11" stroke="#FFF" stroke-width="1.5" stroke-linecap="round"/>';
				break;
			case 'pt': // Portugal
				$inner = '<rect width="9.5" height="16" fill="#006600"/><rect x="9.5" width="14.5" height="16" fill="#FF0000"/><circle cx="9.5" cy="8" r="3" fill="#FFCC00"/><circle cx="9.5" cy="8" r="1.6" fill="#FFF"/><circle cx="9.5" cy="8" r="1" fill="#003399"/>';
				break;
			case 'de': // Germany
				$inner = '<rect width="24" height="5.34" fill="#111"/><rect y="5.33" width="24" height="5.34" fill="#DD0000"/><rect y="10.66" width="24" height="5.34" fill="#FFCE00"/>';
				break;
			case 'it': // Italy
				$inner = '<rect width="8" height="16" fill="#009246"/><rect x="8" width="8" height="16" fill="#FFF"/><rect x="16" width="8" height="16" fill="#CE2B37"/>';
				break;
			case 'nl': // Netherlands
				$inner = '<rect width="24" height="5.34" fill="#AE1C28"/><rect y="5.33" width="24" height="5.34" fill="#FFF"/><rect y="10.66" width="24" height="5.34" fill="#21468B"/>';
				break;
			case 'pl': // Poland
				$inner = '<rect width="24" height="8" fill="#FFF"/><rect y="8" width="24" height="8" fill="#DC143C"/>';
				break;
			case 'tr': // Turkey
				$inner = '<rect width="24" height="16" fill="#E30A17"/><circle cx="10" cy="8" r="4.2" fill="#FFF"/><circle cx="11.2" cy="8" r="3.3" fill="#E30A17"/><polygon points="14.5,8 17.2,9 15.6,6.7 15.6,9.3 17.2,7" fill="#FFF"/>';
				break;
			case 'ja': // Japan
				$inner = '<rect width="24" height="16" fill="#FFF"/><circle cx="12" cy="8" r="4.5" fill="#BC002D"/>';
				break;
			case 'ko': // South Korea
				$inner = '<rect width="24" height="16" fill="#FFF"/><circle cx="12" cy="8" r="4" fill="#CD2E3A"/><path d="M8,8a4,4 0 0,0 8,0a2,2 0 0,0 -4,0a2,2 0 0,1 -4,0z" fill="#0047A0"/>';
				break;
			case 'zh': // China
				$inner = '<rect width="24" height="16" fill="#DE2910"/><polygon points="5,3 6,6 3.3,4.2 6.7,4.2 4,6" fill="#FFDE00"/><circle cx="9.2" cy="2.6" r=".7" fill="#FFDE00"/><circle cx="10.5" cy="4.3" r=".7" fill="#FFDE00"/><circle cx="10.3" cy="6.4" r=".7" fill="#FFDE00"/><circle cx="8.9" cy="7.9" r=".7" fill="#FFDE00"/>';
				break;
			case 'vi': // Vietnam
				$inner = '<rect width="24" height="16" fill="#DA251D"/><polygon points="12,3.5 13.3,7.3 17.2,7.3 14,9.6 15.2,13.3 12,11 8.8,13.3 10,9.6 6.8,7.3 10.7,7.3" fill="#FFFF00"/>';
				break;
			case 'th': // Thailand
				$inner = '<rect width="24" height="16" fill="#A51931"/><rect y="2.6" width="24" height="10.8" fill="#F4F5F8"/><rect y="5.3" width="24" height="5.4" fill="#2D2A4A"/>';
				break;
			case 'id': // Indonesia
				$inner = '<rect width="24" height="8" fill="#CE1126"/><rect y="8" width="24" height="8" fill="#FFF"/>';
				break;
			case 'he': // Israel
				$inner = '<rect width="24" height="16" fill="#FFF"/><rect y="1.8" width="24" height="2.2" fill="#0038B8"/><rect y="12" width="24" height="2.2" fill="#0038B8"/><polygon points="12,5 14.8,9.8 9.2,9.8" fill="none" stroke="#0038B8" stroke-width="1.1"/><polygon points="12,11 14.8,6.2 9.2,6.2" fill="none" stroke="#0038B8" stroke-width="1.1"/>';
				break;
			case 'fa': // Persian
				$inner = '<rect width="24" height="5.34" fill="#239F40"/><rect y="5.33" width="24" height="5.34" fill="#FFF"/><rect y="10.66" width="24" height="5.34" fill="#DA0000"/><circle cx="12" cy="8" r="1.6" fill="#DA0000"/>';
				break;
			case 'sv': // Sweden
				$inner = '<rect width="24" height="16" fill="#006AA7"/><rect x="7" width="3.2" height="16" fill="#FECC02"/><rect y="6.4" width="24" height="3.2" fill="#FECC02"/>';
				break;
			default:
				$inner = '<rect width="24" height="16" fill="#1D2327"/><circle cx="12" cy="8" r="4.5" fill="none" stroke="#FFF" stroke-width="1.3"/><path d="M7.5,8h9M12,3.5v9" stroke="#FFF" stroke-width="1.1"/>';
				break;
		}

		return '<svg class="evot-flag" viewBox="0 0 24 16" width="21" height="14" aria-hidden="true" focusable="false">'
			. '<g>' . $inner . '</g>'
			. '<rect x=".35" y=".35" width="23.3" height="15.3" rx="2" fill="none" stroke="rgba(0,0,0,0.12)" stroke-width=".7"/>'
			. '</svg>';
	}
}
