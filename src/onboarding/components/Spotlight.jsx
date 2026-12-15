/**
 * Spotlight Component
 *
 * SVG mask overlay with a cutout around the target element. The dim layer
 * is visual only, so the admin keeps working in the real screen. A render
 * prop passes the framed rect to the Tooltip.
 *
 * Placement rules (each one fixes a way a frame can land in the wrong place):
 * - the target is the selector's rendered match most in view, never a
 *   hidden one (an inactive tab's pane measures 0 x 0 at the top left);
 * - the frame is re-measured on every scroll (capture phase, so scrolling
 *   inner panes counts too), on resize, and every 200 ms for content that
 *   moves on its own; it follows the target with no easing;
 * - it glides only when the target changes, cutout and frame together;
 * - it frames only what the target's scrolling containers show, it's
 *   clipped to the usable screen (below the admin bar, right of the admin
 *   menu), and when the target is scrolled out of view there's no frame at
 *   all: the tooltip offers "Show me" instead.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useEffect, useRef, createPortal } from '@wordpress/element';
import { findAllTargets, findTarget, getLeftInset, getTopInset, isAboveMenu, scrollIntoComfortableView } from '../dom';

/**
 * How long the frame takes to glide to a new target (ms)
 */
const GLIDE_MS = 320;

/**
 * Measure a selector's target
 *
 * @param {string}  selector Selector list.
 * @param {boolean} group    Frame every rendered match together (rows).
 * @return {Object|null} Rect, or null when nothing is rendered.
 */
const measure = (selector, group = false) => {
	const elements = group ? findAllTargets(selector) : [findTarget(selector)].filter(Boolean);
	if (!elements.length) {
		return null;
	}

	const element = elements[0];
	const rects = elements.map((item) => item.getBoundingClientRect());
	let top = Math.min(...rects.map((rect) => rect.top));
	let left = Math.min(...rects.map((rect) => rect.left));
	let bottom = Math.max(...rects.map((rect) => rect.bottom));
	let right = Math.max(...rects.map((rect) => rect.right));

	// Only the part its scrolling containers show (a wide table row inside a
	// scrolling table, a field inside a scrolled panel).
	for (let node = element.parentElement; node && node !== element.ownerDocument.body; node = node.parentElement) {
		const style = window.getComputedStyle(node);
		const clipX = 'visible' !== style.overflowX;
		const clipY = 'visible' !== style.overflowY;

		if (clipX || clipY) {
			const box = node.getBoundingClientRect();
			if (clipX) {
				left = Math.max(left, box.left);
				right = Math.min(right, box.right);
			}
			if (clipY) {
				top = Math.max(top, box.top);
				bottom = Math.min(bottom, box.bottom);
			}
		}
	}

	// A link in the admin menu, or a screen modal (which sits over the menu,
	// not the admin bar): the frame isn't clipped at the menu's edge.
	const overlay = isAboveMenu(element);

	return { top, left, width: Math.max(0, right - left), height: Math.max(0, bottom - top), overlay };
};

/**
 * Whether two rects are the same to the pixel
 *
 * @param {Object|null} a Rect.
 * @param {Object|null} b Rect.
 * @return {boolean} True when equal.
 */
const sameRect = (a, b) =>
	!!a && !!b && ['top', 'left', 'width', 'height'].every((key) => Math.round(a[key]) === Math.round(b[key]));

/**
 * Ease out (cubic)
 *
 * @param {number} t Progress, 0 to 1.
 * @return {number} Eased progress.
 */
const easeOut = (t) => 1 - Math.pow(1 - t, 3);

/**
 * Spotlight Component
 *
 * @param {Object}   props          Component props
 * @param {string}   props.selector CSS selector list for the target
 * @param {number}   props.padding  Space between the target and the frame (default: 8)
 * @param {boolean}  props.dim      Dim the rest of the screen (default: true)
 * @param {boolean}  props.group    Frame every match of the selector together
 * @param {Function} props.children Render prop: ( frame, { offscreen, showMe } )
 */
const Spotlight = ({ selector, padding = 8, dim = true, group = false, children }) => {
	// The rect shown (it glides), and the target's latest real rect.
	const [shown, setShown] = useState(null);
	const target = useRef(null);
	const glide = useRef(null);
	const glideStart = useRef(0);
	const prevSelector = useRef(selector);

	/**
	 * Track the target
	 */
	useEffect(() => {
		const startGlide = prevSelector.current !== selector;
		prevSelector.current = selector;

		const update = () => {
			const rect = measure(selector, group);
			target.current = rect;

			// While gliding, the animation reads target.current each frame.
			// A glide that stalled (animation frames pause in background
			// tabs) gives way.
			if (glide.current && window.performance.now() - glideStart.current < GLIDE_MS * 3) {
				return;
			}
			if (glide.current) {
				window.cancelAnimationFrame(glide.current);
				glide.current = null;
			}

			setShown((prev) => (sameRect(prev, rect) || (!prev && !rect) ? prev : rect));
		};

		// Glide from the previous frame to the new target.
		if (startGlide) {
			const from = target.current;
			const element = findTarget(selector);

			// A new task's target: scroll only when it's mostly out of view,
			// so the page doesn't move under the admin's hands.
			if (element) {
				scrollIntoComfortableView(element, 0.3);
			}

			if (from) {
				const startedAt = window.performance.now();
				glideStart.current = startedAt;
				const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

				const step = (now) => {
					const to = target.current || measure(selector, group);
					const t = reduceMotion ? 1 : Math.min(1, (now - startedAt) / GLIDE_MS);

					if (!to) {
						glide.current = null;
						setShown(null);
						return;
					}

					const e = easeOut(t);
					setShown({
						top: from.top + (to.top - from.top) * e,
						left: from.left + (to.left - from.left) * e,
						width: from.width + (to.width - from.width) * e,
						height: from.height + (to.height - from.height) * e,
					});

					glide.current = t < 1 ? window.requestAnimationFrame(step) : null;
				};

				glide.current = window.requestAnimationFrame(step);
			}
		} else {
			const element = findTarget(selector);
			if (element) {
				scrollIntoComfortableView(element);
			}
		}

		update();

		let frame = null;
		const onMove = () => {
			if (frame) {
				window.cancelAnimationFrame(frame);
			}
			frame = window.requestAnimationFrame(update);
		};

		// Late-loading content moves targets without resizing or scrolling.
		const interval = setInterval(update, 200);
		window.addEventListener('scroll', onMove, true);
		window.addEventListener('resize', onMove);

		return () => {
			clearInterval(interval);
			window.removeEventListener('scroll', onMove, true);
			window.removeEventListener('resize', onMove);
			if (frame) {
				window.cancelAnimationFrame(frame);
			}
			if (glide.current) {
				window.cancelAnimationFrame(glide.current);
				glide.current = null;
			}
		};
	}, [selector, group]);

	/**
	 * Scroll the target into view (the tooltip's "Show me")
	 */
	const showMe = () => scrollIntoComfortableView(findTarget(selector));

	// The card keeps its place in the tree (overlay, then card) on every
	// path, so React never remounts it: a remount would drop the focus the
	// card took.
	if (!shown) {
		return (
			<>
				{null}
				{typeof children === 'function' ? children(null, { offscreen: false, showMe }) : null}
			</>
		);
	}

	// Clip the frame to the usable screen.
	const minTop = getTopInset() + 4;
	const minLeft = (target.current && target.current.overlay ? 0 : getLeftInset()) + 4;
	const maxBottom = window.innerHeight - 4;
	const maxRight = window.innerWidth - 4;

	const top = Math.max(minTop, shown.top - padding);
	const left = Math.max(minLeft, shown.left - padding);
	const bottom = Math.min(maxBottom, shown.top + shown.height + padding);
	const right = Math.min(maxRight, shown.left + shown.width + padding);

	// Scrolled out of view: no frame, and the tooltip offers to bring it back.
	if (bottom - top < 12 || right - left < 12) {
		return (
			<>
				{null}
				{typeof children === 'function' ? children(null, { offscreen: true, showMe }) : null}
			</>
		);
	}

	const cutout = { x: left, y: top, width: right - left, height: bottom - top, rx: 10 };

	const overlay = createPortal(
		<>
			{dim && (
				<svg
					className="ppq-spotlight__overlay"
					aria-hidden="true"
					style={{
						position: 'fixed',
						inset: 0,
						width: '100%',
						height: '100%',
						zIndex: 99998,
						pointerEvents: 'none',
					}}
				>
					<defs>
						<mask id="ppq-spotlight-mask">
							<rect x="0" y="0" width="100%" height="100%" fill="white" />
							<rect
								x={cutout.x}
								y={cutout.y}
								width={cutout.width}
								height={cutout.height}
								rx={cutout.rx}
								fill="black"
							/>
						</mask>
					</defs>
					{/* Visual only: an SVG mask cuts a visual hole, not a
					    hit-testing one, so with pointer events on the whole page
					    (cutout included) would be unclickable. */}
					<rect
						x="0"
						y="0"
						width="100%"
						height="100%"
						fill="rgba(15, 23, 42, 0.45)"
						mask="url(#ppq-spotlight-mask)"
						style={{ pointerEvents: 'none' }}
					/>
				</svg>
			)}

			<div
				className="ppq-spotlight__highlight"
				aria-hidden="true"
				style={{
					position: 'fixed',
					top: cutout.y,
					left: cutout.x,
					width: cutout.width,
					height: cutout.height,
					borderRadius: cutout.rx,
					zIndex: 99999,
					pointerEvents: 'none',
				}}
			/>
		</>,
		document.body
	);

	return (
		<>
			{overlay}
			{typeof children === 'function'
				? children({ top: cutout.y, left: cutout.x, width: cutout.width, height: cutout.height }, { offscreen: false, showMe })
				: null}
		</>
	);
};

export default Spotlight;
