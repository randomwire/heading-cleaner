<?php
/**
 * Rewrite the heading levels in post_content according to a level map.
 *
 * Handles:
 *   - Gutenberg block content (via parse_blocks + serialize_block), recursing into innerBlocks
 *     and rewriting the inner HTML of core/heading, core/html and core/freeform blocks.
 *   - Classic/HTML content (via DOMDocument).
 *
 * Attributes on heading elements are preserved — only the tag name and the core/heading
 * `level` attribute change.
 */

namespace HeadingCleaner;

use DOMDocument;
use DOMElement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rewriter {

	/**
	 * Apply a level map to a post's content.
	 *
	 * @param string         $post_content Raw post_content.
	 * @param array<int,int> $level_map    [old_level => new_level].
	 * @return string Rewritten post_content. If the map is empty or no headings match,
	 *                the original content is returned unchanged.
	 */
	public function rewrite( string $post_content, array $level_map ): string {
		if ( empty( $level_map ) || '' === trim( $post_content ) ) {
			return $post_content;
		}

		if ( function_exists( 'has_blocks' ) && has_blocks( $post_content ) ) {
			$blocks    = parse_blocks( $post_content );
			$rewritten = array_map(
				fn( $block ) => $this->rewrite_block( $block, $level_map ),
				$blocks
			);
			return serialize_blocks( $rewritten );
		}

		return $this->rewrite_html_fragment( $post_content, $level_map );
	}

	/**
	 * @param array<string,mixed> $block
	 * @param array<int,int>      $map
	 * @return array<string,mixed>
	 */
	private function rewrite_block( array $block, array $map ): array {
		$name = $block['blockName'] ?? null;

		if ( 'core/heading' === $name ) {
			$current_level = isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
			if ( isset( $map[ $current_level ] ) ) {
				$new_level = $map[ $current_level ];

				// Update both the block attribute and the inner HTML — they must match.
				if ( 2 === $new_level ) {
					// WordPress omits `level` when it equals the default (2) to keep serialized
					// block JSON minimal. Remove it rather than writing level=2 explicitly.
					unset( $block['attrs']['level'] );
				} else {
					$block['attrs']['level'] = $new_level;
				}

				$block['innerHTML']    = $this->swap_heading_tag( (string) ( $block['innerHTML'] ?? '' ), $current_level, $new_level );
				$block['innerContent'] = array_map(
					fn( $chunk ) => is_string( $chunk )
						? $this->swap_heading_tag( $chunk, $current_level, $new_level )
						: $chunk,
					$block['innerContent'] ?? []
				);
			}
			return $block;
		}

		if ( 'core/block' === $name ) {
			// Reusable block — out of scope, leave untouched.
			return $block;
		}

		if ( 'core/html' === $name || 'core/freeform' === $name ) {
			$inner = (string) ( $block['innerHTML'] ?? '' );
			$new   = $this->rewrite_html_fragment( $inner, $map );
			if ( $new !== $inner ) {
				$block['innerHTML']    = $new;
				$block['innerContent'] = [ $new ];
			}
			return $block;
		}

		if ( ! empty( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = array_map(
				fn( $child ) => $this->rewrite_block( $child, $map ),
				$block['innerBlocks']
			);
			// innerContent contains a list of strings interleaved with `null` placeholders
			// for each innerBlock. We don't touch those strings here — serialize_block
			// will splice the rewritten innerBlocks back in.
		}

		return $block;
	}

	/**
	 * Swap a single `<hN>...</hN>` tag pair for a different level, preserving attributes.
	 *
	 * We do this with a narrow regex rather than DOMDocument because a core/heading block's
	 * innerHTML is always a single heading element plus surrounding whitespace — no risk of
	 * malformed input, and we avoid DOMDocument's tendency to mangle serialized output.
	 */
	private function swap_heading_tag( string $html, int $from, int $to ): string {
		if ( $from === $to ) {
			return $html;
		}
		$pattern = '/<h' . $from . '(\b[^>]*)>(.*?)<\/h' . $from . '>/is';
		return (string) preg_replace( $pattern, '<h' . $to . '$1>$2</h' . $to . '>', $html, 1 );
	}

	/**
	 * Rewrite headings in a raw HTML fragment using DOMDocument so attributes are preserved.
	 *
	 * @param array<int,int> $map
	 */
	private function rewrite_html_fragment( string $html, array $map ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$doc = HeadingExtractor::load_html_fragment( $html );
		if ( null === $doc ) {
			return $html;
		}

		$root = $doc->getElementById( 'hc-root' );
		if ( ! $root instanceof DOMElement ) {
			// getElementById can return null if the DTD doesn't mark `id` as an ID attribute.
			// Fall back to the first child of the document.
			$root = $doc->firstChild instanceof DOMElement ? $doc->firstChild : null;
		}
		if ( null === $root ) {
			return $html;
		}

		$xpath   = new \DOMXPath( $doc );
		$matches = $xpath->query( './/h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6', $root );
		if ( false === $matches || 0 === $matches->length ) {
			return $html;
		}

		// Collect first, then mutate — mutating while iterating a live NodeList is undefined.
		$to_replace = [];
		foreach ( $matches as $node ) {
			/** @var DOMElement $node */
			$level = (int) substr( $node->tagName, 1 );
			if ( isset( $map[ $level ] ) ) {
				$to_replace[] = [ $node, $map[ $level ] ];
			}
		}

		if ( empty( $to_replace ) ) {
			return $html;
		}

		foreach ( $to_replace as [ $old_node, $new_level ] ) {
			/** @var DOMElement $old_node */
			$new_node = $doc->createElement( 'h' . $new_level );

			// Copy attributes.
			if ( $old_node->hasAttributes() ) {
				foreach ( iterator_to_array( $old_node->attributes ) as $attr ) {
					$new_node->setAttribute( $attr->nodeName, $attr->nodeValue );
				}
			}

			// Move children across.
			while ( $old_node->firstChild ) {
				$new_node->appendChild( $old_node->firstChild );
			}

			$old_node->parentNode->replaceChild( $new_node, $old_node );
		}

		// Serialize only the children of our wrapper div.
		$result = '';
		foreach ( $root->childNodes as $child ) {
			$result .= $doc->saveHTML( $child );
		}

		return $result;
	}
}
