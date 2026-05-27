<?php
/**
 * Extracts an ordered heading outline from post_content, handling both Gutenberg
 * block content and Classic/HTML content.
 */

namespace HeadingCleaner;

use DOMDocument;
use DOMElement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HeadingExtractor {

	/**
	 * Extract a post's heading outline.
	 *
	 * @param string $post_content Raw post_content.
	 * @return array{
	 *     outline:array<int,array{level:int,text:string}>,
	 *     has_reusable_heading:bool
	 * }
	 */
	public function extract( string $post_content ): array {
		$outline              = [];
		$has_reusable_heading = false;

		if ( '' === trim( $post_content ) ) {
			return [
				'outline'              => $outline,
				'has_reusable_heading' => false,
			];
		}

		if ( function_exists( 'has_blocks' ) && has_blocks( $post_content ) ) {
			$blocks = parse_blocks( $post_content );
			$this->walk_blocks( $blocks, $outline, $has_reusable_heading );
		} else {
			$this->extract_from_html( $post_content, $outline );
		}

		return [
			'outline'              => $outline,
			'has_reusable_heading' => $has_reusable_heading,
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks
	 * @param array<int,array{level:int,text:string}> $outline  (by reference)
	 * @param bool                                     $has_reusable_heading (by reference)
	 */
	private function walk_blocks( array $blocks, array &$outline, bool &$has_reusable_heading ): void {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? null;

			if ( null === $name ) {
				// Whitespace / freeform text run between blocks — usually nothing.
				continue;
			}

			if ( 'core/heading' === $name ) {
				$level = isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
				$text  = $this->strip_tags_keep_text( $block['innerHTML'] ?? '' );
				$outline[] = [
					'level' => $level,
					'text'  => $text,
				];
				continue;
			}

			if ( 'core/block' === $name ) {
				// Reusable block — would need to rewrite wp_block CPT which is out of scope.
				// If we were to inspect it we'd still flag it, so only flag if we don't know.
				$has_reusable_heading = true;
				continue;
			}

			if ( 'core/html' === $name || 'core/freeform' === $name ) {
				$this->extract_from_html( (string) ( $block['innerHTML'] ?? '' ), $outline );
				continue;
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->walk_blocks( $block['innerBlocks'], $outline, $has_reusable_heading );
			}
		}
	}

	/**
	 * Append headings from a raw HTML fragment to $outline in document order.
	 *
	 * @param array<int,array{level:int,text:string}> $outline (by reference)
	 */
	private function extract_from_html( string $html, array &$outline ): void {
		if ( '' === trim( $html ) ) {
			return;
		}

		$doc = self::load_html_fragment( $html );
		if ( null === $doc ) {
			return;
		}

		$xpath = new \DOMXPath( $doc );
		$nodes = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );
		if ( false === $nodes ) {
			return;
		}

		foreach ( $nodes as $node ) {
			/** @var DOMElement $node */
			$outline[] = [
				'level' => (int) substr( $node->tagName, 1 ),
				'text'  => trim( preg_replace( '/\s+/u', ' ', (string) $node->textContent ) ),
			];
		}
	}

	/**
	 * Load an HTML fragment into a DOMDocument with UTF-8 and suppressed libxml errors.
	 */
	public static function load_html_fragment( string $html ): ?DOMDocument {
		$doc = new DOMDocument();

		$prev = libxml_use_internal_errors( true );

		// The UTF-8 meta trick ensures DOMDocument treats the input as UTF-8 regardless of
		// what the server default is.
		$wrapped = '<?xml encoding="UTF-8"?><div id="hc-root">' . $html . '</div>';

		$loaded = $doc->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( ! $loaded ) {
			return null;
		}

		return $doc;
	}

	/**
	 * Strip tags but keep visible text, collapsing whitespace.
	 */
	private function strip_tags_keep_text( string $html ): string {
		$text = wp_strip_all_tags( $html );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}
}
