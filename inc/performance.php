<?php
/**
 * Optimizaciones de rendimiento del front-end (P0).
 *
 * - Precarga la imagen LCP de la portada (fondo del hero) para que el navegador
 *   la descubra antes de descargar y parsear style.css.
 * - Añade dimensiones intrínsecas a la imagen destacada del hero para evitar
 *   saltos de layout y el flag de "imagen sin tamaño" de Lighthouse.
 *
 * @package Coco_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Precarga el fondo del hero de la portada (imagen LCP).
 *
 * @return void
 */
function coco_theme_preload_lcp_image() {
	if ( ! is_front_page() ) {
		return;
	}

	$image = get_theme_file_uri( 'assets/images/hero-collection-bg.webp' );

	if ( ! $image ) {
		return;
	}

	printf(
		'<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n",
		esc_url( $image )
	);
}
add_action( 'wp_head', 'coco_theme_preload_lcp_image', 1 );

/**
 * Agrega width/height a la imagen del producto destacado del hero.
 *
 * @param string $block_content Contenido renderizado del bloque.
 * @param array  $block         Datos del bloque.
 * @return string
 */
function coco_theme_add_hero_image_dimensions( $block_content, $block ) {
	if ( ! is_front_page() || empty( $block['blockName'] ) || 'core/image' !== $block['blockName'] ) {
		return $block_content;
	}

	if ( false === strpos( $block_content, 'coco-hero-stage-img-block' ) ) {
		return $block_content;
	}

	if ( false !== strpos( $block_content, 'width=' ) ) {
		return $block_content;
	}

	return str_replace( '<img ', '<img width="330" height="315" ', $block_content );
}
add_filter( 'render_block', 'coco_theme_add_hero_image_dimensions', 10, 2 );
