<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CCM_Scanner {

    /**
     * Known third-party iframe providers mapped to consent categories.
     */
    /**
     * Iframes som ska blockeras helt tills consent ges.
     * YouTube, Vimeo och Google Maps hanteras separat via URL-omskrivning.
     */
    public static function get_iframe_providers() {
        return array(
            'facebook.com/plugins' => array( 'category' => 'marketing', 'provider' => 'Facebook',  'icon' => '&#128172;' ),
            'platform.twitter.com' => array( 'category' => 'marketing', 'provider' => 'Twitter/X', 'icon' => '&#128172;' ),
            'twitter.com'          => array( 'category' => 'marketing', 'provider' => 'Twitter/X', 'icon' => '&#128172;' ),
            'linkedin.com'         => array( 'category' => 'marketing', 'provider' => 'LinkedIn',  'icon' => '&#128172;' ),
            'intercom.io'          => array( 'category' => 'analytics', 'provider' => 'Intercom',  'icon' => '&#128172;' ),
            'intercomcdn.com'      => array( 'category' => 'analytics', 'provider' => 'Intercom',  'icon' => '&#128172;' ),
            'hubspot.com'          => array( 'category' => 'analytics', 'provider' => 'HubSpot',   'icon' => '&#128172;' ),
            'hs-scripts.com'       => array( 'category' => 'analytics', 'provider' => 'HubSpot',   'icon' => '&#128172;' ),
            'hsforms.com'          => array( 'category' => 'analytics', 'provider' => 'HubSpot',   'icon' => '&#128172;' ),
        );
    }

    /**
     * Skriv om iframe-URL:er till privacy-vänliga versioner.
     *
     * YouTube → youtube-nocookie.com (sätter inga cookies)
     * Vimeo → lägg till dnt=1 (Do Not Track)
     * Google Maps → lägg till dnt=1 om möjligt
     *
     * Dessa iframes blockeras INTE utan visas direkt — men utan cookies.
     *
     * @param string $html Sidans HTML.
     * @return string Modifierad HTML.
     */
    public static function rewrite_privacy_iframes( $html ) {
        // YouTube: byt youtube.com till youtube-nocookie.com
        $html = preg_replace(
            '/(<iframe[^>]*\bsrc=["\'])https?:\/\/(www\.)?youtube\.com\/embed\//i',
            '$1https://www.youtube-nocookie.com/embed/',
            $html
        );

        // Vimeo: lägg till dnt=1 om det inte redan finns
        $html = preg_replace_callback(
            '/(<iframe[^>]*\bsrc=["\'])(https?:\/\/player\.vimeo\.com\/video\/[^"\']+)(["\'][^>]*>)/i',
            function ( $matches ) {
                $before = $matches[1];
                $url    = $matches[2];
                $after  = $matches[3];

                // Lägg till dnt=1 om det saknas
                if ( stripos( $url, 'dnt=' ) === false ) {
                    $separator = ( strpos( $url, '?' ) !== false ) ? '&' : '?';
                    $url .= $separator . 'dnt=1';
                }

                return $before . $url . $after;
            },
            $html
        );

        // Vimeo: hantera även data-src (lazy loading)
        $html = preg_replace_callback(
            '/(<iframe[^>]*\bdata-src=["\'])(https?:\/\/player\.vimeo\.com\/video\/[^"\']+)(["\'][^>]*>)/i',
            function ( $matches ) {
                $before = $matches[1];
                $url    = $matches[2];
                $after  = $matches[3];

                if ( stripos( $url, 'dnt=' ) === false ) {
                    $separator = ( strpos( $url, '?' ) !== false ) ? '&' : '?';
                    $url .= $separator . 'dnt=1';
                }

                return $before . $url . $after;
            },
            $html
        );

        return $html;
    }

    public static function init() {
        if ( is_admin() ) {
            return;
        }

        // Clean scan mode: skip all script/iframe blocking so the scanner sees real cookies.
        if ( isset( $_GET['ccm_clean_scan'] ) && wp_verify_nonce( $_GET['ccm_clean_scan'], 'ccm_clean_scan' ) ) {
            return;
        }

        add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ) );
    }

    public static function start_buffer() {
        ob_start( array( __CLASS__, 'process_buffer' ) );
    }

    public static function process_buffer( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        // Skriv om YouTube/Vimeo-iframes till privacy-vänliga versioner
        // (nocookie/dnt=1) istället för att blockera dem
        $html = self::rewrite_privacy_iframes( $html );

        // Convert <script data-cc-category="..." src="..."> to type="text/plain"
        // This ensures scripts are blocked until consent is given.
        //
        // Blockeringen görs alltid, oavsett besökarens samtycke. HTML-koden kan
        // sparas av en sidcache och visas för andra besökare, så servern får
        // aldrig låta en besökares samtycke avgöra vad som skrivs ut. Bannerns JS
        // läser samtyckeskakan i webbläsaren och aktiverar det som är godkänt.

        $html = preg_replace_callback(
            '/<script([^>]*?)data-cc-category=["\']([^"\']+)["\']([^>]*?)>/i',
            function ( $matches ) {
                $before   = $matches[1];
                $category = $matches[2];
                $after    = $matches[3];
                $full     = $before . $after;

                // Don't modify if already type="text/plain"
                if ( stripos( $full, 'type="text/plain"' ) !== false || stripos( $full, "type='text/plain'" ) !== false ) {
                    return $matches[0];
                }

                // Remove any existing type attribute
                $full = preg_replace( '/\s*type\s*=\s*["\'][^"\']*["\']/i', '', $full );

                return '<script type="text/plain" data-cc-category="' . esc_attr( $category ) . '"' . $full . '>';
            },
            $html
        );

        // Auto-block known tracking scripts (GTM, GA, Meta Pixel, etc.)
        // These are blocked even without data-cc-category attribute.
        $auto_block_patterns = array(
            // Analytics
            'googletagmanager.com/gtag/js'   => 'analytics',
            'google-analytics.com/analytics' => 'analytics',
            'googletagmanager.com/gtm.js'    => 'analytics',
            'static.hotjar.com'              => 'analytics',
            'clarity.ms'                     => 'analytics',
            'js.hs-scripts.com'              => 'analytics',
            'js.hs-analytics.net'            => 'analytics',
            'cdn.segment.com'                => 'analytics',
            'cdn.amplitude.com'              => 'analytics',
            'matomo'                         => 'analytics',
            // Marketing
            'connect.facebook.net'           => 'marketing',
            'snap.licdn.com'                 => 'marketing',
            'ads.linkedin.com'               => 'marketing',
            'analytics.tiktok.com'           => 'marketing',
            'static.ads-twitter.com'         => 'marketing',
            'bat.bing.com'                   => 'marketing',
            'ct.pinterest.com'               => 'marketing',
            'sc-static.net'                  => 'marketing',
            'alb.reddit.com'                 => 'marketing',
        );

        $html = preg_replace_callback(
            '/<script([^>]*?)src=["\']([^"\']+)["\']([^>]*?)>/i',
            function ( $matches ) use ( $auto_block_patterns ) {
                $before = $matches[1];
                $src    = $matches[2];
                $after  = $matches[3];
                $full   = $before . $after;

                // Skip if already has data-cc-category (handled by the earlier regex)
                if ( stripos( $full, 'data-cc-category' ) !== false ) {
                    return $matches[0];
                }

                // Skip if already type="text/plain"
                if ( stripos( $full, 'type="text/plain"' ) !== false ) {
                    return $matches[0];
                }

                // Check if src matches a known tracking script
                $category = '';
                foreach ( $auto_block_patterns as $pattern => $cat ) {
                    if ( stripos( $src, $pattern ) !== false ) {
                        $category = $cat;
                        break;
                    }
                }

                if ( ! $category ) {
                    return $matches[0];
                }

                // Block by changing type and adding category attribute
                $full = preg_replace( '/\s*type\s*=\s*["\'][^"\']*["\']/i', '', $full );

                return '<script type="text/plain" data-cc-category="' . esc_attr( $category ) . '" src="' . esc_attr( $src ) . '"' . $full . '>';
            },
            $html
        );

        // Spärra inline-skript som hör till ett spärrat skript (se metoden).
        $html = self::block_dependent_inline_scripts( $html );

        // Block third-party iframes until consent is given
        $html = preg_replace_callback(
            '/<iframe\b([^>]*?)>/is',
            array( __CLASS__, 'replace_iframe' ),
            $html
        );

        // Kom ihåg vilka kategorier skript och iframes är märkta med, så att
        // bannern visar kategorin även innan dess cookies har registrerats.
        if ( class_exists( 'CoCookie_Compliance_Checks' ) ) {
            CoCookie_Compliance_Checks::note_script_categories(
                CoCookie_Compliance_Checks::find_script_categories( $html )
            );
        }

        return $html;
    }

    /**
     * Spärrar WordPress inline-skript "<handle>-js-after" när huvudskriptet
     * "<handle>-js" är spärrat, med samma kategori.
     *
     * Exempel: Site Kit skriver ut gtag.js (google_gtagjs-js) och direkt efter
     * ett inline-skript (google_gtagjs-js-after) med gtag('config', 'G-…').
     * Spärras bara gtag.js ligger config-kommandot ändå kvar i dataLayer. Finns
     * GTM på sidan läser GTM kön, laddar GA4 själv förbi spärren och skickar
     * sidvisningen innan besökaren svarat, med nekat samtycke. Efter godkännandet
     * skickas den inte igen, så besökets källa försvinner (GA4 visar
     * "Unassigned"). Verifierat på serwent.no 2026-12-17. Med inline-skriptet
     * spärrat hamnar config i kön först när bannern aktiverar det, efter
     * samtyckesuppdateringen.
     *
     * Bara "-js-after" spärras. "-js-before" och "-js-extra" kan innehålla
     * Consent Mode-defaults och data som andra skript behöver.
     *
     * @param string $html Sidans HTML.
     * @return string
     */
    private static function block_dependent_inline_scripts( $html ) {
        if ( ! preg_match_all( '/<script\b[^>]*\btype=["\']text\/plain["\'][^>]*>/i', $html, $tags ) ) {
            return $html;
        }

        // Handtag för spärrade huvudskript => kategori.
        $blocked = array();
        foreach ( $tags[0] as $tag ) {
            if ( preg_match( '/\bid=["\']([^"\']+)-js["\']/i', $tag, $id_match )
                && preg_match( '/\bdata-cc-category=["\']([^"\']+)["\']/i', $tag, $cat_match ) ) {
                $blocked[ $id_match[1] ] = $cat_match[1];
            }
        }
        if ( ! $blocked ) {
            return $html;
        }

        return preg_replace_callback(
            '/<script\b[^>]*\bid=["\']([^"\']+)-js-after["\'][^>]*>/i',
            function ( $matches ) use ( $blocked ) {
                $tag    = $matches[0];
                $handle = $matches[1];

                if ( ! isset( $blocked[ $handle ] ) || stripos( $tag, 'text/plain' ) !== false ) {
                    return $tag;
                }

                $tag = preg_replace( '/\s*\btype\s*=\s*["\'][^"\']*["\']/i', '', $tag );

                return preg_replace(
                    '/^<script\b/i',
                    '<script type="text/plain" data-cc-category="' . esc_attr( $blocked[ $handle ] ) . '"',
                    $tag,
                    1
                );
            },
            $html
        );
    }

    /**
     * Replace a matched iframe tag with a consent placeholder if it matches
     * a known third-party provider or has a manual data-cc-category attribute.
     * Görs alltid, oavsett samtycke (se process_buffer). Bannerns JS sätter
     * tillbaka iframen i webbläsaren för den som har godkänt kategorin.
     */
    private static function replace_iframe( $matches ) {
        $full_tag   = $matches[0];
        $attributes = $matches[1];

        // Extract src
        $src = '';
        if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attributes, $src_match ) ) {
            $src = $src_match[1];
        }

        // Check for manual data-cc-category
        $manual_category = '';
        if ( preg_match( '/\bdata-cc-category\s*=\s*["\']([^"\']+)["\']/i', $attributes, $cat_match ) ) {
            $manual_category = $cat_match[1];
        }

        // Determine provider info
        $category = '';
        $provider = '';
        $icon     = '&#9654;';

        if ( $manual_category ) {
            $category = $manual_category;
            $provider = '';
        } elseif ( $src ) {
            $providers = self::get_iframe_providers();
            foreach ( $providers as $domain => $info ) {
                if ( stripos( $src, $domain ) !== false ) {
                    $category = $info['category'];
                    $provider = $info['provider'];
                    $icon     = $info['icon'];
                    break;
                }
            }
        }

        // Not a known provider and no manual category — leave unchanged
        if ( ! $category ) {
            return $full_tag;
        }

        // Neutralisera iframen istället för att ersätta med div.
        // Behåller <iframe>-taggen (så tredjeparts-JS som PowerPack inte kraschar)
        // men tar bort src och lägger det i data-cc-src istället.
        $neutralized = $attributes;

        // Hämta eventuell data-src (lazy load, t.ex. PowerPack/Beaver Builder)
        $lazy_src = '';
        if ( preg_match( '/\bdata-src\s*=\s*["\']([^"\']+)["\']/i', $attributes, $lazy_match ) ) {
            $lazy_src = $lazy_match[1];
        }

        // Använd data-src som källa om den finns (den är den "riktiga" URL:en vid lazy load)
        $real_src = $lazy_src ?: $src;

        // Neutralisera: sätt src och data-src till about:blank
        if ( $src ) {
            $neutralized = preg_replace( '/\bsrc\s*=\s*["\'][^"\']+["\']/i', 'src="about:blank"', $neutralized );
        }
        if ( $lazy_src ) {
            $neutralized = preg_replace( '/\bdata-src\s*=\s*["\'][^"\']+["\']/i', 'data-src="about:blank"', $neutralized );
        }

        // Lägg till data-attribut för consent-hantering
        $neutralized .= ' data-cc-src="' . esc_attr( $real_src ) . '"';
        $neutralized .= ' data-cc-category="' . esc_attr( $category ) . '"';

        // Bygg placeholder-overlay som visas ovanpå den tomma iframen
        $category_label = 'analytics' === $category
            ? __( 'analys', 'cocookie' )
            : __( 'marknadsförings', 'cocookie' );

        $provider_text = $provider
            ? '<p>' . sprintf( __( 'Det här innehållet tillhandahålls av %s.', 'cocookie' ), '<strong>' . esc_html( $provider ) . '</strong>' ) . '</p>'
            : '';

        $placeholder_html = '<div class="ccm-iframe-placeholder cocookie-iframe-placeholder" data-cc-category="' . esc_attr( $category ) . '" data-cc-src="' . esc_attr( $src ) . '" style="position:relative;">'
            . '<div class="ccm-iframe-placeholder-inner cocookie-iframe-placeholder__inner" style="position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;background:rgba(240,241,243,0.95);z-index:1;">'
            . '<div style="text-align:center;padding:20px;">'
            . '<span class="ccm-iframe-icon cocookie-iframe-placeholder__icon">' . $icon . '</span>'
            . $provider_text
            . '<p>' . sprintf( __( 'Klicka för att godkänna %s-cookies och ladda innehållet.', 'cocookie' ), '<strong>' . esc_html( $category_label ) . '</strong>' ) . '</p>'
            . '<button class="ccm-iframe-accept cocookie-iframe-placeholder__btn" type="button">' . __( 'Godkänn och visa', 'cocookie' ) . '</button>'
            . '</div>'
            . '</div>'
            . '</div>';

        // Wrappa iframen i en container med overlay
        return '<div style="position:relative;">'
            . '<iframe' . $neutralized . '></iframe>'
            . $placeholder_html
            . '</div>';

    }
}
