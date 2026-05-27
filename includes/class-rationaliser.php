<?php
/**
 * Pure heading-level algorithm. No WordPress dependencies — unit-testable in isolation.
 */

namespace HeadingCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rationaliser {

	const DIAG_ALREADY_OK      = 'already_ok';
	const DIAG_NO_HEADINGS     = 'no_headings';
	const DIAG_NEEDS_SHIFT     = 'needs_shift';
	const DIAG_NEEDS_REVIEW    = 'needs_review';
	const DIAG_CANNOT_AUTO_FIX = 'cannot_auto_fix';

	/**
	 * Compute the level map from the levels present in a post body.
	 *
	 * The rule: find the highest-rank (numerically smallest) level present in H2..H6
	 * and shift every level down by that offset so the top level becomes H2.
	 * Levels below H2 are clamped at H2 (we never produce an in-body H1).
	 *
	 * @param int[] $levels_found Unique set of heading levels present (any of 1..6).
	 * @return array<int,int> Map of old level => new level. Only changed levels are included.
	 */
	public static function compute_level_map( array $levels_found ): array {
		// Ignore H1 — the post title owns it and we never rewrite it.
		$body = array_values( array_filter( $levels_found, static fn( $l ) => $l >= 2 && $l <= 6 ) );

		if ( empty( $body ) ) {
			return [];
		}

		$min = min( $body );
		if ( $min <= 2 ) {
			return [];
		}

		$offset  = $min - 2;
		$present = array_fill_keys( $body, true );
		$map     = [];
		for ( $lvl = 2; $lvl <= 6; $lvl++ ) {
			if ( ! isset( $present[ $lvl ] ) ) {
				continue; // Don't include noise entries for levels that aren't in the post.
			}
			$target = max( 2, $lvl - $offset );
			if ( $target !== $lvl ) {
				$map[ $lvl ] = $target;
			}
		}
		return $map;
	}

	/**
	 * Diagnose a post's outline and decide what action (if any) is appropriate.
	 *
	 * @param array<int,array{level:int,text:string}> $outline Ordered list of headings as they
	 *                                                         appear in the post body.
	 * @param bool                                    $has_reusable_heading Whether the post
	 *                                                         contains a heading inside a reusable
	 *                                                         block we cannot safely rewrite.
	 * @return array{
	 *     status:string,
	 *     map:array<int,int>,
	 *     reasons:string[],
	 *     levels:int[]
	 * }
	 */
	public static function diagnose( array $outline, bool $has_reusable_heading = false ): array {
		$reasons = [];

		if ( empty( $outline ) ) {
			return [
				'status'  => self::DIAG_NO_HEADINGS,
				'map'     => [],
				'reasons' => $reasons,
				'levels'  => [],
			];
		}

		$levels        = array_map( static fn( $h ) => (int) $h['level'], $outline );
		$unique_levels = array_values( array_unique( $levels ) );
		sort( $unique_levels );

		$has_body_h1 = in_array( 1, $unique_levels, true );
		if ( $has_body_h1 ) {
			$reasons[] = 'contains_body_h1';
		}

		// Walk the body-level outline in document order and look for gaps of > 1.
		$has_gap  = false;
		$seen_max = 0;
		foreach ( $outline as $h ) {
			$lvl = (int) $h['level'];
			if ( $lvl < 2 ) {
				continue;
			}
			if ( $seen_max === 0 ) {
				$seen_max = $lvl;
				continue;
			}
			if ( $lvl > $seen_max + 1 ) {
				$has_gap = true;
			}
			if ( $lvl > $seen_max ) {
				$seen_max = $lvl;
			}
		}
		if ( $has_gap ) {
			$reasons[] = 'hierarchy_gap';
		}

		$map = self::compute_level_map( $unique_levels );

		// Flag reviews.
		if ( $has_body_h1 || $has_gap ) {
			return [
				'status'  => self::DIAG_NEEDS_REVIEW,
				'map'     => [], // don't auto-apply for review cases
				'reasons' => $reasons,
				'levels'  => $unique_levels,
			];
		}

		if ( ! empty( $map ) ) {
			// Auto-fixable shift. If there are reusable-block headings we can still rewrite
			// the rest of the post, but surface a note.
			if ( $has_reusable_heading ) {
				$reasons[] = 'reusable_block_headings_skipped';
			}
			return [
				'status'  => self::DIAG_NEEDS_SHIFT,
				'map'     => $map,
				'reasons' => $reasons,
				'levels'  => $unique_levels,
			];
		}

		if ( $has_reusable_heading ) {
			return [
				'status'  => self::DIAG_CANNOT_AUTO_FIX,
				'map'     => [],
				'reasons' => [ 'reusable_block_headings_only' ],
				'levels'  => $unique_levels,
			];
		}

		return [
			'status'  => self::DIAG_ALREADY_OK,
			'map'     => [],
			'reasons' => $reasons,
			'levels'  => $unique_levels,
		];
	}

	/**
	 * Apply a level map to an outline to produce the proposed outline shown in the preview.
	 *
	 * @param array<int,array{level:int,text:string}> $outline
	 * @param array<int,int>                          $map
	 * @return array<int,array{level:int,text:string}>
	 */
	public static function apply_map_to_outline( array $outline, array $map ): array {
		foreach ( $outline as &$h ) {
			$lvl = (int) $h['level'];
			if ( isset( $map[ $lvl ] ) ) {
				$h['level'] = $map[ $lvl ];
			}
		}
		unset( $h );
		return $outline;
	}
}
