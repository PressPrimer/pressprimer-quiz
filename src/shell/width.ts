/**
 * Dashboard width: out of a narrow theme column.
 *
 * The shell renders inside the theme's content column, which some themes keep
 * narrow (Twenty Twenty-Five: about 645px). With "Wide" or "Full width" (the
 * dashboard block's own alignment, else Settings → General → Dashboard width)
 * the container carries data-ppq-width, and this sizes it against the window:
 * wide up to the theme's wide size (1340px when the theme sets none), full to
 * the window, with a 16px gutter each side. It measures where the theme put
 * the container and shifts it from there, so it lands the same whether the
 * theme widens aligned content itself or not, and never makes the page scroll
 * sideways. Left/right in RTL too (relative offset, not margins).
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

const GUTTER = 16;
const DEFAULT_WIDE = 1340;

/**
 * The theme's wide size in pixels (block themes and theme.json), else 1340.
 *
 * @return {number} Pixels.
 */
function wideSize(): number {
	const value = window
		.getComputedStyle( document.documentElement )
		.getPropertyValue( '--wp--style--global--wide-size' )
		.trim();

	if ( ! value ) {
		return DEFAULT_WIDE;
	}

	// The value may be a length in any unit, or clamp(); let the browser resolve it.
	const probe = document.createElement( 'div' );
	probe.style.cssText = `position:absolute;visibility:hidden;height:0;width:${ value }`;
	document.body.appendChild( probe );
	const px = probe.getBoundingClientRect().width;
	probe.remove();

	return px > 0 ? px : DEFAULT_WIDE;
}

/**
 * Size the shell container for its width mode, now and on every resize.
 *
 * @param {HTMLElement} container The #ppq-shell container.
 */
export function applyShellWidth( container: HTMLElement ): void {
	const mode = container.dataset.ppqWidth;
	if ( 'wide' !== mode && 'full' !== mode ) {
		return;
	}

	const style = container.style;
	let frame = 0;

	const fit = (): void => {
		frame = 0;

		// The window without its scroll bar.
		const viewport = document.documentElement.clientWidth;
		const limit = 'wide' === mode ? wideSize() : Infinity;
		const width = Math.max( 0, Math.min( limit, viewport - 2 * GUTTER ) );

		// The width first, from the theme's own position, then the shift.
		style.setProperty( 'width', `${ width }px`, 'important' );
		style.setProperty( 'max-width', 'none', 'important' );
		style.setProperty( 'margin-left', '0', 'important' );
		style.setProperty( 'margin-right', '0', 'important' );
		style.setProperty( 'position', 'relative' );
		style.setProperty( 'left', '0px' );

		const natural = container.getBoundingClientRect().left;
		const target = ( viewport - width ) / 2;

		style.setProperty( 'left', `${ Math.round( target - natural ) }px` );
	};

	const schedule = (): void => {
		if ( ! frame ) {
			frame = window.requestAnimationFrame( fit );
		}
	};

	fit();
	window.addEventListener( 'resize', schedule );

	// A scroll bar appearing or leaving changes the window's usable width.
	if ( 'ResizeObserver' in window ) {
		new window.ResizeObserver( schedule ).observe( document.documentElement );
	}
}
