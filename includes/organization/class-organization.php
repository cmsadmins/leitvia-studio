<?php
/**
 * The organization behind the site: kind of business, address and the details search engines read.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Organization;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the organization details of the Studio settings (organization_*) and builds the schema.org node from them,
 * which News\Schema prints on the front page as a node of its own and in posts as publisher. Add-ons read the same
 * details through leitvia_studio_organization_details().
 */
final class Organization {

	/**
	 * Kinds of business the settings offer: Organization, NGO for a club, an association or a charity, or LocalBusiness
	 * and some of its types on schema.org.
	 */
	public const TYPES = array( 'Organization', 'NGO', 'LocalBusiness', 'HomeAndConstructionBusiness', 'GeneralContractor', 'Electrician', 'Plumber', 'HVACBusiness', 'RoofingContractor', 'HousePainter', 'AutoRepair', 'Restaurant', 'CafeOrCoffeeShop', 'Store', 'HealthAndBeautyBusiness', 'LodgingBusiness', 'ProfessionalService', 'LegalService', 'AccountingService', 'FinancialService', 'RealEstateAgent' );

	/**
	 * Days of opening hours, as schema.org names them, in the order of the week.
	 */
	public const DAYS = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

	/**
	 * A time of opening hours, HH:MM from 00:00 to 23:59, as JSON Schema pattern (no delimiters).
	 */
	public const TIME = '^([01]\d|2[0-3]):[0-5]\d$';

	/**
	 * A founding date: YYYY, YYYY-MM or YYYY-MM-DD, or empty, as JSON Schema pattern (no delimiters).
	 */
	public const DATE = '^(\d{4}(-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?)?)?$';

	/**
	 * The first year of the copyright line, YYYY or empty, as JSON Schema pattern (no delimiters).
	 */
	public const YEAR = '^(\d{4})?$';

	/**
	 * Coordinates of the place: latitude and longitude in degrees, a comma between, or empty, as JSON Schema pattern
	 * (no delimiters), such as 48.10933, 11.73288.
	 */
	public const GEO = '^(-?([0-8]?\d(\.\d{1,7})?|90(\.0{1,7})?), ?-?((1[0-7]\d|0?\d?\d)(\.\d{1,7})?|180(\.0{1,7})?))?$';

	/**
	 * Fields of leitvia/set-organization, each stored as the setting organization_<field>.
	 */
	public const FIELDS = array( 'type', 'description', 'logo', 'street', 'postal_code', 'city', 'country', 'phone', 'email', 'contact_type', 'founding_date', 'founder', 'geo', 'copyright_since', 'copyright_holder', 'area_served', 'opening_hours', 'same_as', 'people' );

	/**
	 * Setting with the values of a language (set-organization language): the fields of LANGUAGE_FIELDS by language
	 * slug of Polylang. Pages in that language show them in place of the values for all languages.
	 */
	public const LANGUAGES = 'organization_languages';

	/**
	 * Fields of set-organization that take a value per language.
	 */
	public const LANGUAGE_FIELDS = array( 'description', 'contact_type', 'founder', 'copyright_holder', 'area_served', 'people' );

	/**
	 * Most characters of the description of the organization (field description of set-organization).
	 */
	public const DESCRIPTION_MAX = 500;

	/**
	 * Settings of the rating of the organization (field aggregate_rating of set-organization), by key of the field.
	 */
	public const RATING_FIELDS = array(
		'value'      => 'organization_rating_value',
		'count'      => 'organization_rating_count',
		'source_url' => 'organization_rating_source',
		'confirmed'  => 'organization_rating_confirmed',
	);

	/**
	 * Most rows of opening hours kept.
	 */
	private const MAX_HOURS = 14;

	/**
	 * Most rows of special hours kept (holidays, closing days, other dates with their own hours).
	 */
	private const MAX_SPECIAL_HOURS = 30;

	/**
	 * Most people of the organization (field people of set-organization).
	 */
	public const MAX_PEOPLE = 10;

	/**
	 * Most profiles and most topics of one person.
	 */
	public const MAX_PERSON_ENTRIES = 20;

	/**
	 * The organization from the settings: kind of business (Organization unless the setting names one of TYPES), name
	 * and address of the site, its description, the media ID of the logo for structured data (0 for the site logo), address, phone, email, founding date, founder or owner, the start year and holder of the
	 * copyright line, area served, opening hours, profiles, the people (people()) and the rating (rating()). Empty strings and lists where
	 * nothing is set.
	 *
	 * @return array{type: string, name: string, url: string, description: string, logo: int, street: string, postal_code: string, city: string, country: string, phone: string, email: string, contact_type: string, founding_date: string, founder: string, geo: list<float>, copyright_since: string, copyright_holder: string, area_served: list<string>, opening_hours: list<array{days: list<string>, opens: string, closes: string}>, same_as: list<string>, people: list<array<string, mixed>>, aggregate_rating: array{value: string, count: int, source_url: string, confirmed: bool}|null}
	 */
	public static function details(): array {
		$type    = leitvia_studio_setting( 'organization_type' );
		$text    = static fn( string $field ): string => (string) self::setting( $field );
		$list    = static fn( string $field ): array => array_values( array_filter( (array) self::setting( $field ), 'is_string' ) );
		$details = array(
			'type'             => is_string( $type ) && in_array( $type, self::TYPES, true ) ? $type : 'Organization',
			'name'             => \LeitviaStudio\News\Schema::text( get_bloginfo( 'name' ) ),
			'url'              => home_url( '/' ),
			'description'      => $text( 'description' ),
			'logo'             => (int) leitvia_studio_setting( 'organization_logo' ),
			'street'           => $text( 'street' ),
			'postal_code'      => $text( 'postal_code' ),
			'city'             => $text( 'city' ),
			'country'          => $text( 'country' ),
			'phone'            => $text( 'phone' ),
			'email'            => $text( 'email' ),
			'contact_type'     => '' === $text( 'contact_type' ) ? 'customer service' : $text( 'contact_type' ),
			'founding_date'    => $text( 'founding_date' ),
			'founder'          => $text( 'founder' ),
			'geo'              => self::geo( $text( 'geo' ) ),
			'copyright_since'  => $text( 'copyright_since' ),
			'copyright_holder' => $text( 'copyright_holder' ),
			'area_served'      => $list( 'area_served' ),
			'opening_hours'    => self::hours( leitvia_studio_setting( 'organization_opening_hours' ) ),
			'same_as'          => $list( 'same_as' ),
			'people'           => self::people(),
			'aggregate_rating' => self::rating(),
		);
		return $details;
	}

	/**
	 * The rating of the organization on another site as set with set-organization: value (1 to 5), count of reviews,
	 * the https address where it is shown and whether a person confirmed it; null without a value. Structured data and
	 * the star in an SEO title use it only when confirmed, with a count and a source.
	 *
	 * @return array{value: string, count: int, source_url: string, confirmed: bool}|null
	 */
	public static function rating(): ?array {
		$value = (string) leitvia_studio_setting( self::RATING_FIELDS['value'] );
		return '' === $value ? null : array(
			'value'      => $value,
			'count'      => (int) leitvia_studio_setting( self::RATING_FIELDS['count'] ),
			'source_url' => (string) leitvia_studio_setting( self::RATING_FIELDS['source_url'] ),
			'confirmed'  => (bool) leitvia_studio_setting( self::RATING_FIELDS['confirmed'] ),
		);
	}

	/**
	 * The rating when it may be shown: confirmed, with a count and a source; else null.
	 *
	 * @return array{value: string, count: int, source_url: string, confirmed: bool}|null
	 */
	public static function confirmed_rating(): ?array {
		$rating = self::rating();
		return $rating && $rating['confirmed'] && $rating['count'] > 0 && '' !== $rating['source_url'] ? $rating : null;
	}

	/**
	 * Start year and holder of the copyright line of the theme Leitvia (filter leitvia_copyright of its binding
	 * leitvia/site-meta): the settings copyright_since and copyright_holder fill what the binding of the line leaves
	 * empty, so every footer shows the years and the holder without markup of its own.
	 *
	 * @param mixed $copyright since and holder from the binding arguments.
	 * @return array{since: string, holder: string}
	 */
	public static function copyright( $copyright ): array {
		$copyright = is_array( $copyright ) ? $copyright : array();
		$details   = self::details();
		$pick      = static fn( string $key, string $saved ): string => '' !== (string) ( $copyright[ $key ] ?? '' ) ? (string) $copyright[ $key ] : $saved;
		return array(
			'since'  => $pick( 'since', $details['copyright_since'] ),
			'holder' => $pick( 'holder', $details['copyright_holder'] ),
		);
	}

	/**
	 * The @id of the organization node: the address of the site with #organization.
	 */
	public static function id(): string {
		return home_url( '/#organization' );
	}

	/**
	 * The organization as schema.org node with @id: type, name, address of the site, description, postal address, phone, email,
	 * founding date, the founder (person()), area served and profiles where they are set, a confirmed rating (confirmed_rating()) as
	 * aggregateRating, the logo (logo()), and for a local business the
	 * opening hours and the logo as image. Opening hours stay out of an Organization, which schema.org does not give
	 * them; with a phone or an email every type gets a ContactPoint (contactType from the setting, customer service by
	 * default) with the opening hours as hoursAvailable.
	 *
	 * @return array<string, mixed>
	 */
	public static function node(): array {
		$details = self::details();
		$node    = array(
			'@type' => $details['type'],
			'@id'   => self::id(),
			'name'  => $details['name'],
			'url'   => $details['url'],
		);
		if ( '' !== $details['description'] ) {
			$node['description'] = $details['description'];
		}
		$address = array_filter(
			array(
				'streetAddress'   => $details['street'],
				'postalCode'      => $details['postal_code'],
				'addressLocality' => $details['city'],
				'addressCountry'  => $details['country'],
			)
		);
		if ( $address ) {
			$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		}
		$node += array_filter(
			array(
				'telephone'    => self::schema_phone( $details ),
				'email'        => $details['email'],
				'foundingDate' => $details['founding_date'],
				'areaServed'   => $details['area_served'],
				'sameAs'       => $details['same_as'],
			)
		);
		if ( '' !== $details['founder'] ) {
			$node['founder'] = self::person( $details['founder'] );
		}
		// The people of the settings (owner, team) as employees, so they stand in the graph without a page of their own.
		$staff = array_values( array_filter( $details['people'], static fn( array $profile ): bool => mb_strtolower( $profile['name'] ) !== mb_strtolower( trim( $details['founder'] ) ) ) );
		if ( $staff ) {
			$node['employee'] = array_map( static fn( array $profile ): array => self::person( $profile['name'] ), $staff );
		}
		// Opening hours and place belong to a LocalBusiness; an Organization and an NGO name their service times only.
		$local = ! in_array( $details['type'], array( 'Organization', 'NGO' ), true );
		if ( $local && $details['geo'] ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => $details['geo'][0],
				'longitude' => $details['geo'][1],
			);
		}
		if ( $local && $details['opening_hours'] ) {
			$node['openingHoursSpecification'] = self::hours_specification( $details['opening_hours'] );
		}
		$special = $local ? self::special_hours( leitvia_studio_setting( 'organization_special_hours' ) ) : array();
		if ( $special ) {
			$node['specialOpeningHoursSpecification'] = self::special_specification( $special );
		}
		// A ContactPoint for every type, so an Organization names its service times too (hoursAvailable).
		if ( '' !== $details['phone'] || '' !== $details['email'] ) {
			$node['contactPoint'] = array( '@type' => 'ContactPoint' ) + array_filter(
				array(
					'telephone'      => self::schema_phone( $details ),
					'email'          => $details['email'],
					'contactType'    => $details['contact_type'],
					'hoursAvailable' => self::hours_specification( $details['opening_hours'] ),
				)
			);
		}
		$rating = self::confirmed_rating();
		if ( $rating ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (float) $rating['value'],
				'bestRating'  => 5,
				'reviewCount' => $rating['count'],
				'url'         => $rating['source_url'],
			);
		}
		$logo = self::logo();
		if ( $logo ) {
			$node['logo'] = $logo;
			if ( $local ) {
				$node['image'] = $logo['url'];
			}
		}
		return $node;
	}

	/**
	 * Special hours as schema.org OpeningHoursSpecification nodes with validFrom and validThrough, and dayOfWeek when
	 * the row holds only some weekdays; a closed day is 00:00 to 00:00, as Google reads it.
	 *
	 * @param list<array{from: string, to: string, days: list<string>, closed: bool, opens: string, closes: string, label: string}> $rows Rows of special_hours().
	 * @return list<array<string, mixed>>
	 */
	private static function special_specification( array $rows ): array {
		return array_map(
			static fn( array $row ): array => array_filter(
				array(
					'@type'        => 'OpeningHoursSpecification',
					'name'         => $row['label'],
					'validFrom'    => $row['from'],
					'validThrough' => $row['to'],
					'dayOfWeek'    => $row['days'],
					'opens'        => $row['closed'] ? '00:00' : $row['opens'],
					'closes'       => $row['closed'] ? '00:00' : $row['closes'],
				),
				static fn( $value ) => '' !== $value && array() !== $value
			),
			$rows
		);
	}

	/**
	 * Opening hours as schema.org OpeningHoursSpecification nodes.
	 *
	 * @param list<array{days: list<string>, opens: string, closes: string}> $rows Rows of hours().
	 * @return list<array<string, mixed>>
	 */
	private static function hours_specification( array $rows ): array {
		return array_map(
			static fn( array $row ): array => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $row['days'],
				'opens'     => $row['opens'],
				'closes'    => $row['closes'],
			),
			$rows
		);
	}

	/**
	 * Logo: the logo for structured data (setting organization_logo, field logo of set-organization), else the custom
	 * logo of the header, each when it is a raster image of at least News\Schema::LOGO_MIN pixels in both directions,
	 * else the site icon in its 512 px size under the same rule, else none. An SVG has no pixel size and never
	 * qualifies. A separate logo lets the header keep a light logo for a dark background while search engines, which
	 * show logos on white, get a dark one.
	 *
	 * @return array{"@type": string, url: string, width: int, height: int}|null
	 */
	private static function logo(): ?array {
		$min      = \LeitviaStudio\News\Schema::LOGO_MIN;
		$icon_url = get_site_icon_url( 512 );
		$icon     = $icon_url ? wp_get_attachment_image_src( (int) get_option( 'site_icon' ), array( 512, 512 ) ) : false;
		if ( $icon ) {
			$icon[0] = $icon_url;
		}
		$own = (int) leitvia_studio_setting( 'organization_logo' );
		foreach ( array( $own ? wp_get_attachment_image_src( $own, 'full' ) : false, wp_get_attachment_image_src( (int) get_theme_mod( 'custom_logo' ), 'full' ), $icon ) as $logo ) {
			if ( $logo && $logo[1] >= $min && $logo[2] >= $min ) {
				return array(
					'@type'  => 'ImageObject',
					'url'    => $logo[0],
					'width'  => $logo[1],
					'height' => $logo[2],
				);
			}
		}
		return null;
	}

	/**
	 * The people of the organization as set-organization stores them (setting organization_people), see clean_people().
	 *
	 * @return list<array{name: string, job_title: string, description: string, image: int, same_as: list<string>, knows_about: list<string>, page: int}>
	 */
	public static function people(): array {
		$people   = self::clean_people( self::setting( 'people' ) );
		$language = self::language();
		if ( '' === $language || isset( self::languages()[ $language ]['people'] ) || ! function_exists( 'pll_get_post' ) ) {
			return $people;
		}
		// The page of a person in the language of the page shown: its translation, where it has one.
		foreach ( $people as &$person ) {
			$translation    = $person['page'] ? (int) pll_get_post( $person['page'], $language ) : 0;
			$person['page'] = $translation ? $translation : $person['page'];
		}
		unset( $person );
		return $people;
	}

	/**
	 * Value of the setting organization_<field>: the value of the language shown (LANGUAGES) where it has one, else
	 * the value for all languages.
	 *
	 * @param string $field Field of set-organization, such as description.
	 */
	public static function setting( string $field ): mixed {
		$own = self::languages()[ self::language() ] ?? array();
		return in_array( $field, self::LANGUAGE_FIELDS, true ) && array_key_exists( $field, $own ) ? $own[ $field ] : leitvia_studio_setting( 'organization_' . $field );
	}

	/**
	 * The values per language as set-organization stores them (LANGUAGES), by language slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function languages(): array {
		$stored = leitvia_studio_setting( self::LANGUAGES );
		return is_array( $stored ) ? array_filter( $stored, 'is_array' ) : array();
	}

	/**
	 * Slug of the language Polylang shows, '' without Polylang or outside a language.
	 */
	private static function language(): string {
		return function_exists( 'pll_current_language' ) ? (string) pll_current_language( 'slug' ) : '';
	}

	/**
	 * Valid profiles of people: name (required, each name once), job title, description, image (media ID), profiles on
	 * other sites (same_as, https addresses), topics (knows_about) and page (ID of the page about the person, such as
	 * the author page of leitvia/update-content author_page). At most MAX_PEOPLE, each list at most MAX_PERSON_ENTRIES.
	 *
	 * @param mixed $rows Submitted rows.
	 * @return list<array{name: string, job_title: string, description: string, image: int, same_as: list<string>, knows_about: list<string>, page: int}>
	 */
	public static function clean_people( $rows ): array {
		$list  = static function ( $items, bool $urls ): array {
			$items = array_map(
				static fn( $item ): string => ! is_string( $item ) ? '' : ( $urls ? ( str_starts_with( $item, 'https://' ) ? esc_url_raw( $item, array( 'https' ) ) : '' ) : sanitize_text_field( $item ) ),
				is_array( $items ) ? $items : array()
			);
			return array_slice( array_values( array_unique( array_filter( $items ) ) ), 0, self::MAX_PERSON_ENTRIES );
		};
		$clean = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row  = is_array( $row ) ? $row : array();
			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$key  = mb_strtolower( $name );
			if ( '' === $name || isset( $clean[ $key ] ) ) {
				continue;
			}
			$clean[ $key ] = array(
				'name'        => $name,
				'job_title'   => sanitize_text_field( (string) ( $row['job_title'] ?? '' ) ),
				'description' => sanitize_textarea_field( (string) ( $row['description'] ?? '' ) ),
				'image'       => absint( $row['image'] ?? 0 ),
				'same_as'     => $list( $row['same_as'] ?? array(), true ),
				'knows_about' => $list( $row['knows_about'] ?? array(), false ),
				'page'        => absint( $row['page'] ?? 0 ),
			);
		}
		return array_slice( array_values( $clean ), 0, self::MAX_PEOPLE );
	}

	/**
	 * The profile of a person by name, the case aside; null without one.
	 *
	 * @param string $name Name of the person.
	 * @return array{name: string, job_title: string, description: string, image: int, same_as: list<string>, knows_about: list<string>, page: int}|null
	 */
	public static function profile( string $name ): ?array {
		foreach ( self::people() as $profile ) {
			if ( 0 === strcasecmp( $profile['name'], trim( $name ) ) ) {
				return $profile;
			}
		}
		return null;
	}

	/**
	 * Address of the published page of the profile of a person (people()), '' without one.
	 *
	 * @param string $name Name of the person.
	 */
	public static function page( string $name ): string {
		$profile = self::profile( $name );
		return $profile && $profile['page'] && 'publish' === get_post_status( $profile['page'] ) ? (string) get_permalink( $profile['page'] ) : '';
	}

	/**
	 * The @id of a person: the address of the site with #person- and the name as slug. The founder of the organization,
	 * the author of an article and the main entity of a profile page share it.
	 *
	 * @param string $name Name of the person.
	 */
	public static function person_id( string $name ): string {
		return home_url( '/#person-' . sanitize_title( $name ) );
	}

	/**
	 * Person node of a name with its @id (person_id()) and, with a profile (people()), job title, description, image,
	 * profiles (sameAs), topics (knowsAbout), the organization as employer (worksFor) and the address of its published
	 * page as url. $url stands in for a profile without a page and a person without a profile; $extra fills what the
	 * profile leaves empty, such as the biography of a user account.
	 *
	 * @param string               $name  Name of the person.
	 * @param string               $url   Address of a page about the person, '' for none.
	 * @param array<string, mixed> $extra Schema.org properties for where the profile has none.
	 * @return array<string, mixed>
	 */
	public static function person( string $name, string $url = '', array $extra = array() ): array {
		$profile = self::profile( $name );
		$page    = self::page( $name );
		$node    = array(
			'@type' => 'Person',
			'@id'   => self::person_id( $name ),
			'name'  => $profile ? $profile['name'] : trim( $name ),
		) + array_filter( array( 'url' => '' !== $page ? $page : $url ) );
		if ( $profile ) {
			$image = $profile['image'] ? wp_get_attachment_image_url( $profile['image'], 'large' ) : '';
			$node += array_filter(
				array(
					'jobTitle'    => $profile['job_title'],
					'description' => $profile['description'],
					'image'       => is_string( $image ) ? $image : '',
					'sameAs'      => $profile['same_as'],
					'knowsAbout'  => $profile['knows_about'],
					'worksFor'    => array( '@id' => self::id() ),
				)
			);
		}
		return $node + array_filter( $extra );
	}

	/**
	 * Name of the person a page is about: the profile whose page it is, else the author without an account of a
	 * published post that links to it (leitvia/update-content author_page) while that author has no profile with a page
	 * of its own; '' when it is about no person. So a person gets one ProfilePage: a post that names another page, such
	 * as a booking page, as author page does not make that page a second profile.
	 *
	 * @param int $page Page ID.
	 */
	public static function person_of_page( int $page ): string {
		$profiled = array();
		foreach ( self::people() as $profile ) {
			if ( $page === $profile['page'] ) {
				return $profile['name'];
			}
			if ( $profile['page'] ) {
				$profiled[] = mb_strtolower( $profile['name'] );
			}
		}
		$posts = get_posts(
			array(
				'post_type'   => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => \LeitviaStudio\News\Schema::AUTHOR_PAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few posts name an author page.
				'meta_value'  => (string) $page, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		$name  = $posts ? trim( (string) get_post_meta( (int) $posts[0], \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) ) : '';
		return in_array( mb_strtolower( $name ), $profiled, true ) ? '' : $name;
	}

	/**
	 * Valid rows of opening hours: known days in the order of the week, opens and closes as HH:MM. A row without a day
	 * or with a wrong time is dropped, at most MAX_HOURS stay.
	 *
	 * @param mixed $rows Submitted rows.
	 * @return list<array{days: list<string>, opens: string, closes: string}>
	 */
	public static function hours( $rows ): array {
		$clean = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row    = is_array( $row ) ? $row : array();
			$days   = array_values( array_intersect( self::DAYS, array_filter( (array) ( $row['days'] ?? array() ), 'is_string' ) ) );
			$opens  = is_string( $row['opens'] ?? null ) ? $row['opens'] : '';
			$closes = is_string( $row['closes'] ?? null ) ? $row['closes'] : '';
			if ( $days && preg_match( '#' . self::TIME . '#', $opens ) && preg_match( '#' . self::TIME . '#', $closes ) ) {
				$clean[] = array(
					'days'   => $days,
					'opens'  => $opens,
					'closes' => $closes,
				);
			}
		}
		return array_slice( $clean, 0, self::MAX_HOURS );
	}

	/**
	 * Valid rows of special hours: from a real date YYYY-MM-DD, to the same or a later date (else the date from), and
	 * either closed or opens and closes as HH:MM. A row without a real date, or open with a wrong time, is dropped; the
	 * label is plain text of at most 100 characters. Days limit a row to those weekdays of its period (known days in
	 * the order of the week, empty for every day), such as a summer season with other hours on the weekend. At most
	 * MAX_SPECIAL_HOURS stay, in the given order.
	 *
	 * @param mixed $rows Submitted rows.
	 * @return list<array{from: string, to: string, days: list<string>, closed: bool, opens: string, closes: string, label: string}>
	 */
	public static function special_hours( $rows ): array {
		$date  = static fn( $value ): string => is_string( $value ) && preg_match( '#^\d{4}-\d{2}-\d{2}$#', $value ) && checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ) ? $value : '';
		$clean = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row    = is_array( $row ) ? $row : array();
			$from   = $date( $row['from'] ?? '' );
			$to     = $date( $row['to'] ?? '' );
			$closed = filter_var( $row['closed'] ?? false, FILTER_VALIDATE_BOOLEAN );
			$opens  = is_string( $row['opens'] ?? null ) ? $row['opens'] : '';
			$closes = is_string( $row['closes'] ?? null ) ? $row['closes'] : '';
			$times  = preg_match( '#' . self::TIME . '#', $opens ) && preg_match( '#' . self::TIME . '#', $closes );
			if ( '' !== $from && ( $closed || $times ) ) {
				$clean[] = array(
					'from'   => $from,
					'to'     => '' !== $to && $to >= $from ? $to : $from,
					'days'   => array_values( array_intersect( self::DAYS, array_filter( (array) ( $row['days'] ?? array() ), 'is_string' ) ) ),
					'closed' => $closed,
					'opens'  => $closed ? '' : $opens,
					'closes' => $closed ? '' : $closes,
					'label'  => mb_substr( sanitize_text_field( (string) ( $row['label'] ?? '' ) ), 0, 100 ),
				);
			}
		}
		return array_slice( $clean, 0, self::MAX_SPECIAL_HOURS );
	}

	/**
	 * The phone of the details for structured data: E.164 where dial() gets it, else as written.
	 *
	 * @param array<string, mixed> $details details().
	 */
	private static function schema_phone( array $details ): string {
		$dial = self::dial( (string) $details['phone'], (string) $details['country'] );
		return '' === $dial ? (string) $details['phone'] : $dial;
	}

	/**
	 * Calling codes of the countries a site of Leitvia names most, for dial().
	 */
	private const CALLING_CODES = array(
		'DE' => '49',
		'AT' => '43',
		'CH' => '41',
		'LI' => '423',
		'LU' => '352',
		'NL' => '31',
		'BE' => '32',
		'FR' => '33',
		'IT' => '39',
		'ES' => '34',
		'GB' => '44',
		'IE' => '353',
		'DK' => '45',
		'PL' => '48',
		'CZ' => '420',
		'US' => '1',
		'CA' => '1',
	);

	/**
	 * A phone number in the international form E.164 (+498913941116) for structured data and tel: links: a leading +
	 * or 00 stays international (a trunk zero in brackets, +49 (0)89, is dropped), a national number with its trunk
	 * zero gets the calling code of the country. '' when the number is no phone number or the country has no code here.
	 *
	 * @param string $phone   Phone as written in the settings, such as 089 13941116.
	 * @param string $country Country code of two letters, such as DE.
	 */
	public static function dial( string $phone, string $country ): string {
		$phone = trim( $phone );
		if ( ! preg_match( '/^\+?[\d\s()\/.-]+$/', $phone ) ) {
			return '';
		}
		$digits = (string) preg_replace( '/\D/', '', (string) preg_replace( '/\(0\)/', '', $phone ) );
		if ( str_starts_with( $phone, '+' ) ) {
			$number = $digits;
		} elseif ( str_starts_with( $digits, '00' ) ) {
			$number = substr( $digits, 2 );
		} elseif ( str_starts_with( $digits, '0' ) && isset( self::CALLING_CODES[ strtoupper( $country ) ] ) ) {
			$number = self::CALLING_CODES[ strtoupper( $country ) ] . substr( $digits, 1 );
		} else {
			return '';
		}
		return strlen( $number ) >= 6 && strlen( $number ) <= 15 ? '+' . $number : '';
	}

	/**
	 * Latitude and longitude of a setting organization_geo (GEO), an empty list when it is empty or no place on earth.
	 *
	 * @param string $geo Setting, such as 48.10933, 11.73288.
	 * @return list<float>
	 */
	public static function geo( string $geo ): array {
		if ( ! preg_match( '#' . self::GEO . '#D', $geo ) || '' === $geo ) {
			return array();
		}
		return array_map( 'floatval', array_map( 'trim', explode( ',', $geo ) ) );
	}
}
