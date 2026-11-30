/**
 * Tour DOM helpers
 *
 * Reading the real screens: which element a step points at, and what the
 * admin has done there so far.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

/**
 * Whether an element is rendered with a size (not display:none, not an
 * inactive tab's pane)
 *
 * @param {Element} element Element.
 * @return {boolean} True when it has a box.
 */
export const isRendered = (element) => {
	if (!element || !element.getClientRects().length) {
		return false;
	}

	const rect = element.getBoundingClientRect();
	if (rect.width < 1 || rect.height < 1) {
		return false;
	}

	return window.getComputedStyle(element).visibility !== 'hidden';
};

/**
 * Whether an element sits over the admin menu's column: in the menu itself,
 * or in a screen modal (which covers it)
 *
 * @param {Element|null} element Element.
 * @return {boolean} True when the admin menu doesn't hide it.
 */
export const isAboveMenu = (element) => !!element && !!element.closest('#adminmenuwrap, .ant-modal-wrap');

/**
 * How much of an element's box is on the usable screen (0 to 1)
 *
 * The usable screen starts below the fixed admin bar and right of the
 * admin menu: a button behind the admin bar isn't in view. A link in the
 * admin menu is.
 *
 * @param {Element} element Element.
 * @return {number} Visible share of its area.
 */
const viewportShare = (element) => {
	const rect = element.getBoundingClientRect();
	const leftInset = isAboveMenu(element) ? 0 : getLeftInset();
	const width = Math.max(0, Math.min(rect.right, window.innerWidth) - Math.max(rect.left, leftInset));
	const height = Math.max(0, Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, getTopInset()));
	const area = rect.width * rect.height;

	return area > 0 ? (width * height) / area : 0;
};

/**
 * The element a selector list points at
 *
 * The first selector with a rendered match wins. Among its matches, the one
 * most in view wins: the editors have a Save button at the top and another
 * lower down, and the one the admin can see is the one to point at.
 *
 * @param {string} selector Comma-separated selector alternatives.
 * @return {Element|null} Element, or null when none is rendered.
 */
export const findTarget = (selector) => {
	if (!selector) {
		return null;
	}

	for (const alternative of selector.split(',').map((s) => s.trim()).filter(Boolean)) {
		let matches;
		try {
			matches = [...document.querySelectorAll(alternative)].filter(isRendered);
		} catch (e) {
			continue;
		}

		if (!matches.length) {
			continue;
		}

		if (matches.length === 1) {
			return matches[0];
		}

		return matches.reduce((best, element) => (viewportShare(element) > viewportShare(best) ? element : best));
	}

	return null;
};

/**
 * Every rendered match of a selector list
 *
 * For a target that is a group (the questions a run made, as rows).
 *
 * @param {string} selector Comma-separated selectors.
 * @return {Element[]} Elements, in document order per selector.
 */
export const findAllTargets = (selector) =>
	(selector || '')
		.split(',')
		.map((s) => s.trim())
		.filter(Boolean)
		.flatMap((alternative) => {
			try {
				return [...document.querySelectorAll(alternative)];
			} catch (e) {
				return [];
			}
		})
		.filter(isRendered);

/**
 * Whether a selector has a rendered match
 *
 * @param {string} selector Selector.
 * @return {boolean} True when it does.
 */
export const isShown = (selector) => !!findTarget(selector);

/**
 * An attribute of the first element matching a selector
 *
 * @param {string} selector Selector.
 * @param {string} name     Attribute name.
 * @return {string} Value, or '' when absent.
 */
export const readAttr = (selector, name) => {
	const element = document.querySelector(selector);
	return element ? element.getAttribute(name) || '' : '';
};

/**
 * A numeric attribute of the first element matching a selector
 *
 * @param {string} selector Selector.
 * @param {string} name     Attribute name.
 * @return {number} Value, or 0.
 */
export const readNumber = (selector, name) => parseInt(readAttr(selector, name), 10) || 0;

/**
 * The trimmed value of the first input matching a selector
 *
 * @param {string} selector Selector.
 * @return {string} Value, or ''.
 */
export const readValue = (selector) => {
	const element = document.querySelector(selector);
	return element && typeof element.value === 'string' ? element.value.trim() : '';
};

/**
 * Whether one of the screen's own Ant Design modals is open
 *
 * Closed modals keep their wrapper in the DOM, hidden.
 *
 * @return {boolean} True when a modal is showing.
 */
export const isScreenModalOpen = () => getOpenModalWraps().length > 0;

/**
 * The screen's open modals
 *
 * @return {Element[]} Their wraps (Ant Design keeps a closed modal's wrap,
 *     hidden).
 */
export const getOpenModalWraps = () =>
	[...document.querySelectorAll('.ant-modal-wrap')].filter((wrap) => window.getComputedStyle(wrap).display !== 'none');

/**
 * What the admin has typed inside an element, in brief
 *
 * Changes whenever they type or paste there: the lengths of its fields and
 * of its editor frames (TinyMCE edits in an iframe).
 *
 * @param {Element|null} element Element.
 * @return {string} Signature ('' for no element).
 */
export const contentSignature = (element) => {
	if (!element) {
		return '';
	}

	const fields = element.matches('input, textarea') ? [element] : [...element.querySelectorAll('input, textarea')];
	const parts = fields.map((field) => field.value.length);

	element.querySelectorAll('iframe').forEach((frame) => {
		try {
			parts.push(frame.contentDocument.body.textContent.length);
		} catch (e) {
			// Another origin's frame: nothing to read.
		}
	});

	if (element.isContentEditable) {
		parts.push(element.textContent.length);
	}

	return parts.join(',');
};

/**
 * The top of the usable screen (below the fixed admin bar)
 *
 * @return {number} Pixels from the viewport top.
 */
export const getTopInset = () => {
	const adminBar = document.getElementById('wpadminbar');
	if (!adminBar || window.getComputedStyle(adminBar).position !== 'fixed') {
		return 0;
	}

	return Math.max(0, adminBar.getBoundingClientRect().bottom);
};

/**
 * The left edge of the content area (right of the admin menu)
 *
 * @return {number} Pixels from the viewport left.
 */
export const getLeftInset = () => {
	const adminMenu = document.getElementById('adminmenuwrap');
	if (!adminMenu || !isRendered(adminMenu)) {
		return 0;
	}

	return Math.max(0, adminMenu.getBoundingClientRect().right);
};

/**
 * The nearest ancestor that scrolls on its own (not the page)
 *
 * @param {Element} element Element.
 * @return {Element|null} The scrolling ancestor, or null.
 */
const getScrollParent = (element) => {
	for (let node = element.parentElement; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
		const overflowY = window.getComputedStyle(node).overflowY;
		if (['auto', 'scroll', 'overlay'].includes(overflowY) && node.scrollHeight > node.clientHeight + 1) {
			return node;
		}
	}

	return null;
};

/**
 * Scroll an element into comfortable view, unless it's already there
 *
 * Accounts for the fixed admin bar, and leaves room for the tooltip.
 *
 * @param {Element} element  Element.
 * @param {number}  minShare Leave it alone when at least this share of it
 *                           is in view (0 to 1). Default 1: fully in view.
 */
export const scrollIntoComfortableView = (element, minShare = 1) => {
	if (!element) {
		return;
	}

	const rect = element.getBoundingClientRect();
	const top = getTopInset() + 16;
	const bottom = window.innerHeight - 16;

	if ((rect.top >= top && rect.bottom <= bottom) || (minShare < 1 && viewportShare(element) >= minShare)) {
		return;
	}

	const room = bottom - top;
	// Tall targets start at the top; others sit a third of the way down,
	// leaving room for the tooltip below them.
	const offset = rect.height >= room * 0.7 ? 0 : Math.min(room / 3, (room - rect.height) / 2);
	const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	// Inside something that scrolls on its own (a tall modal, whose wrap
	// scrolls, not the page): let the browser scroll every level.
	if (getScrollParent(element)) {
		element.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
		return;
	}

	window.scrollTo({
		top: Math.max(0, window.scrollY + rect.top - top - offset),
		behavior: reduceMotion ? 'auto' : 'smooth',
	});
};
