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
 * Sirve en WebP las imágenes del tema referenciadas desde contenido guardado.
 *
 * La portada tiene el `<img>` del hero guardado en la base de datos con la
 * extensión .jpg original; acá se reemplaza por la variante .webp al renderizar.
 *
 * @param string $block_content Contenido del bloque.
 * @return string
 */
function coco_theme_swap_theme_images_to_webp( $block_content ) {
	if ( false === strpos( $block_content, 'assets/images/' ) ) {
		return $block_content;
	}

	$images = array(
		'hero-sunscreen-beach',
		'fav-protector',
		'fav-rizador',
		'cat-belleza',
		'cat-moda',
		'cat-hogar',
		'cat-accesorios',
		'default-logo',
	);

	foreach ( $images as $name ) {
		$block_content = str_replace(
			'assets/images/' . $name . '.jpg',
			'assets/images/' . $name . '.webp',
			$block_content
		);
	}

	return $block_content;
}
add_filter( 'render_block', 'coco_theme_swap_theme_images_to_webp', 5 );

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
 * Declara el ancho real de las imágenes del loop de WooCommerce.
 *
 * En móvil la grilla de productos es de 2 columnas (~44vw), pero WooCommerce
 * declara `100vw`; el navegador termina descargando una imagen 2-3x más grande
 * de lo que se muestra.
 *
 * @param array  $attr       Atributos de la imagen.
 * @param int    $attachment ID del adjunto.
 * @param string $size       Tamaño solicitado.
 * @return array
 */
function coco_theme_loop_image_sizes( $attr, $attachment, $size ) {
	$is_loop_size = is_string( $size ) && 'woocommerce_thumbnail' === $size;
	$is_secondary = isset( $attr['class'] ) && false !== strpos( (string) $attr['class'], 'coco-loop-secondary-img' );

	if ( $is_loop_size || $is_secondary ) {
		$attr['sizes'] = '(max-width: 640px) 44vw, 300px';
	}

	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'coco_theme_loop_image_sizes', 10, 3 );

/**
 * Resuelve el ID de un adjunto desde la URL de una de sus variantes (-WxH).
 *
 * @param string $url URL de la imagen.
 * @return int
 */
function coco_theme_attachment_id_from_url( $url ) {
	static $cache = array();

	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}

	$original = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]{3,4}$)/i', '', $url );
	$id       = attachment_url_to_postid( $original );

	if ( ! $id && $original !== $url ) {
		$id = attachment_url_to_postid( $url );
	}

	$cache[ $url ] = (int) $id;

	return $cache[ $url ];
}

/**
 * Corrige `sizes` y agrega `srcset` a las imágenes de bloques del contenido.
 *
 * Las tarjetas de "favoritos" están guardadas como HTML plano: no tienen
 * srcset ni sizes y el navegador descarga la variante de 1024 px para un
 * espacio de ~90 px en móvil.
 *
 * @param string $block_content Contenido renderizado.
 * @param array  $block         Datos del bloque.
 * @return string
 */
function coco_theme_optimize_block_images( $block_content, $block ) {
	if ( is_admin() || empty( $block['blockName'] ) || 'core/image' !== $block['blockName'] ) {
		return $block_content;
	}

	if ( false === strpos( $block_content, '<img' ) ) {
		return $block_content;
	}

	$sizes = '';
	if ( false !== strpos( $block_content, 'coco-fav-card-img-wrap' ) ) {
		$sizes = '(max-width: 640px) 22vw, 320px';
	} elseif ( false !== strpos( $block_content, 'coco-catalog-img-container' ) ) {
		$sizes = '(max-width: 640px) 44vw, 300px';
	} elseif ( false !== strpos( $block_content, 'coco-hero-stage-img-block' ) ) {
		$sizes = '(max-width: 640px) 55vw, 330px';
	}

	if ( '' === $sizes && false === strpos( $block_content, 'srcset=' ) ) {
		return $block_content;
	}

	$result = preg_replace_callback(
		'/<img\b[^>]*>/i',
		function ( $matches ) use ( $sizes ) {
			$img = $matches[0];

			if ( false === strpos( $img, 'srcset=' ) ) {
				if ( preg_match( '/\ssrc="([^"]+)"/i', $img, $src_match ) ) {
					$src = html_entity_decode( $src_match[1], ENT_QUOTES, 'UTF-8' );

					if ( false !== strpos( $src, '/wp-content/uploads/' ) ) {
						$id = coco_theme_attachment_id_from_url( $src );

						if ( $id ) {
							$srcset = wp_get_attachment_image_srcset( $id, 'large' );

							if ( $srcset ) {
								$img = preg_replace( '/\ssrc="/i', ' srcset="' . esc_attr( $srcset ) . '" src="', $img, 1 );
							}
						}
					}
				}
			}

			if ( '' !== $sizes ) {
				if ( preg_match( '/\ssizes="/i', $img ) ) {
					$img = preg_replace( '/\ssizes="[^"]*"/i', ' sizes="' . esc_attr( $sizes ) . '"', $img, 1 );
				} else {
					$img = preg_replace( '/<img\b/i', '<img sizes="' . esc_attr( $sizes ) . '"', $img, 1 );
				}
			}

			return $img;
		},
		$block_content
	);

	return is_string( $result ) ? $result : $block_content;
}
add_filter( 'render_block', 'coco_theme_optimize_block_images', 20, 2 );

/**
 * Carga Sign in with Google solo en las páginas donde se usa el botón.
 *
 * Site Kit imprime los scripts de Google Identity (incluido
 * accounts.google.com/gsi/client, ~104 KB) en el pie de todas las páginas.
 * El botón solo existe en wp-login.php, en Mi Cuenta y en el perfil de
 * wp-admin, así que en el resto se bloquea el tag completo.
 *
 * @param bool $blocked Si el tag debe bloquearse.
 * @return bool
 */
function coco_theme_conditional_siwg( $blocked ) {
	// wp-admin (perfil: conectar/desconectar la cuenta de Google).
	if ( is_admin() ) {
		return false;
	}

	// wp-login.php (incluye las acciones de autenticación de Site Kit).
	$is_login = function_exists( 'is_login' )
		? is_login()
		: ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] );

	if ( $is_login ) {
		return false;
	}

	// Mi Cuenta de WooCommerce (formulario de acceso).
	if ( function_exists( 'is_account_page' ) && is_account_page() ) {
		return false;
	}

	// Páginas que usen el bloque, el shortcode o wp_login_form.
	if ( is_singular() ) {
		$post = get_post();

		if ( $post instanceof WP_Post ) {
			$has_block = has_block( 'google-site-kit/sign-in-with-google', $post );

			if ( $has_block
				|| has_shortcode( $post->post_content, 'site_kit_sign_in_with_google' )
				|| has_shortcode( $post->post_content, 'wp_login_form' ) ) {
				return false;
			}
		}
	}

	return true;
}
add_filter( 'googlesitekit_sign-in-with-google_tag_blocked', 'coco_theme_conditional_siwg' );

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
