/**
 * Tooltip placement
 *
 * Puts the tooltip beside the framed target without covering it: the
 * preferred side if it has room, else the side with the most room, shifted
 * along that side to stay on screen, with the arrow still aimed at the
 * target. When no side has room (a target as big as the screen), the
 * tooltip docks in a corner: the one covering the least of the target and
 * none of the controls the admin needs next (the Correct buttons).
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { getLeftInset, getTopInset } from './dom';

const GAP = 14;
const MARGIN = 12;
const ARROW_EDGE = 22;

const OPPOSITE = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

/**
 * Clamp a number
 *
 * @param {number} value Value.
 * @param {number} min   Minimum.
 * @param {number} max   Maximum (wins over min).
 * @return {number} Clamped value.
 */
const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

/**
 * The usable screen
 *
 * @return {Object} { top, left, right, bottom }.
 */
const getBounds = () => ({
	top: getTopInset() + MARGIN,
	left: getLeftInset() + MARGIN,
	right: window.innerWidth - MARGIN,
	bottom: window.innerHeight - MARGIN,
});

/**
 * How much more a covered control counts than a covered target
 */
const AVOID_WEIGHT = 10;

/**
 * Dock the tooltip in a corner
 *
 * The corner that covers the least of the target, and above all of the
 * controls to keep visible. Corners within 5% of the card's area of each
 * other count as equal, and the first in order wins: bottom right (where a
 * card with nothing to point at goes, and away from the left-hand controls
 * the editors put first), bottom left, top right, top left.
 *
 * @param {Object|null} target Target rect, or null.
 * @param {Object}      size   Tooltip { width, height }.
 * @param {Object[]}    avoid  Rects to keep visible.
 * @return {Object} { top, left, side: 'dock', arrow: null }.
 */
export const dock = (target, size, avoid = []) => {
	const bounds = getBounds();
	const top = bounds.top;
	const bottom = Math.max(bounds.top, bounds.bottom - size.height);
	const left = bounds.left;
	const right = Math.max(bounds.left, bounds.right - size.width);

	const corners = [
		{ top: bottom, left: right },
		{ top: bottom, left },
		{ top, left: right },
		{ top, left },
	];

	// The area of a rect the card would cover in a corner.
	const covered = (corner, rect) => {
		if (!rect) {
			return 0;
		}
		const width = Math.max(0, Math.min(corner.left + size.width, rect.left + rect.width) - Math.max(corner.left, rect.left));
		const height = Math.max(0, Math.min(corner.top + size.height, rect.top + rect.height) - Math.max(corner.top, rect.top));
		return width * height;
	};

	const score = (corner) => covered(corner, target) + AVOID_WEIGHT * avoid.reduce((sum, rect) => sum + covered(corner, rect), 0);
	const tie = 0.05 * size.width * size.height;

	const best = corners.reduce((winner, corner) => (score(corner) < score(winner) - tie ? corner : winner));

	return { ...best, side: 'dock', arrow: null };
};

/**
 * Place the tooltip beside a target
 *
 * @param {Object}   target    Framed rect { top, left, width, height }.
 * @param {Object}   size      Tooltip { width, height }.
 * @param {string}   preferred Preferred side.
 * @param {Object[]} avoid     Rects to keep visible when it has to dock.
 * @return {Object} { top, left, side, arrow } — arrow is the offset of the
 *     arrow along the tooltip's edge, in pixels.
 */
export const place = (target, size, preferred = 'bottom', avoid = []) => {
	const bounds = getBounds();
	const targetRight = target.left + target.width;
	const targetBottom = target.top + target.height;

	const room = {
		top: target.top - bounds.top,
		bottom: bounds.bottom - targetBottom,
		left: target.left - bounds.left,
		right: bounds.right - targetRight,
	};

	const needs = {
		top: size.height + GAP,
		bottom: size.height + GAP,
		left: size.width + GAP,
		right: size.width + GAP,
	};

	const order = [
		preferred,
		OPPOSITE[preferred],
		...Object.keys(room)
			.filter((side) => side !== preferred && side !== OPPOSITE[preferred])
			.sort((a, b) => room[b] - room[a]),
	];

	const side = order.find((candidate) => room[candidate] >= needs[candidate]);

	if (!side) {
		return dock(target, size, avoid);
	}

	let top;
	let left;
	let arrow;

	if ('top' === side || 'bottom' === side) {
		top = 'top' === side ? target.top - size.height - GAP : targetBottom + GAP;
		left = clamp(target.left + (target.width - size.width) / 2, bounds.left, bounds.right - size.width);
		arrow = clamp(target.left + target.width / 2 - left, ARROW_EDGE, size.width - ARROW_EDGE);
	} else {
		left = 'left' === side ? target.left - size.width - GAP : targetRight + GAP;
		// Tall targets: line up with the target's top, not its middle.
		const preferredTop = target.height > size.height * 1.5 ? target.top + 8 : target.top + (target.height - size.height) / 2;
		top = clamp(preferredTop, bounds.top, bounds.bottom - size.height);
		const visibleTop = Math.max(target.top, bounds.top);
		const visibleBottom = Math.min(targetBottom, bounds.bottom);
		const aimY = target.height > size.height * 1.5 ? Math.min(visibleTop + 40, (visibleTop + visibleBottom) / 2) : (visibleTop + visibleBottom) / 2;
		arrow = clamp(aimY - top, ARROW_EDGE, size.height - ARROW_EDGE);
	}

	return { top, left, side, arrow };
};
