/**
 * Date Utilities for Reports
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

/**
 * Today's date on the site's clock (YYYY-MM-DD)
 *
 * Attempt times are stored in the site's time zone, so the presets count days
 * on that clock, not the browser's or UTC (which made "Last 7 days" shift by a
 * day near midnight). The site's zone and its current UTC offset come from the
 * Reports page data; without them, the browser's own date is used.
 *
 * @param {Date} now The moment to read (default: now).
 * @return {string} YYYY-MM-DD.
 */
export const getSiteToday = (now = new Date()) => {
	const { timezone = '', utcOffset = null } = window.pressprimerQuizReportsData || {};

	if (timezone) {
		try {
			const parts = new Intl.DateTimeFormat('en-US', {
				timeZone: timezone,
				year: 'numeric',
				month: '2-digit',
				day: '2-digit',
			}).formatToParts(now);
			const part = (type) => parts.find((p) => p.type === type).value;
			return `${part('year')}-${part('month')}-${part('day')}`;
		} catch (e) {
			// A manual offset such as "+05:00" in an older browser: use the offset.
		}
	}

	// wp_localize_script() sends numbers as strings.
	const offset = null === utcOffset || '' === utcOffset ? NaN : Number(utcOffset);
	if (Number.isFinite(offset)) {
		return new Date(now.getTime() + offset * 1000).toISOString().slice(0, 10);
	}

	const pad = (n) => String(n).padStart(2, '0');
	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};

/**
 * Shift a YYYY-MM-DD date by whole days
 *
 * @param {string} ymd  The date.
 * @param {number} days Days to add (negative to go back).
 * @return {string} YYYY-MM-DD.
 */
const addDays = (ymd, days) => {
	const date = new Date(`${ymd}T00:00:00Z`);
	date.setUTCDate(date.getUTCDate() + days);
	return date.toISOString().slice(0, 10);
};

/**
 * Get date range based on preset
 *
 * Both dates are on the site's clock and inclusive: the server reads "to"
 * through 23:59:59, so a preset ends today.
 *
 * @param {string} preset Preset name (7days, 30days, 90days, all)
 * @param {Date}   now    The moment to count from (default: now).
 * @return {Object} Date range with from and to dates (YYYY-MM-DD format)
 */
export const getDateRange = (preset, now = new Date()) => {
	const spans = { '7days': 7, '30days': 30, '90days': 90 };

	// "All" and unknown presets: no filtering.
	if (!spans[preset]) {
		return { from: null, to: null };
	}

	const to = getSiteToday(now);

	// Today counts as the first day.
	return { from: addDays(to, 1 - spans[preset]), to };
};

/**
 * Format elapsed time from milliseconds
 *
 * @param {number} ms Milliseconds
 * @return {string} Formatted time string
 */
export const formatTime = (ms) => {
	if (!ms) return '-';
	const seconds = Math.floor(ms / 1000);
	const minutes = Math.floor(seconds / 60);
	const hours = Math.floor(minutes / 60);

	if (hours > 0) {
		return `${hours}h ${minutes % 60}m`;
	}
	if (minutes > 0) {
		return `${minutes}m ${seconds % 60}s`;
	}
	return `${seconds}s`;
};

/**
 * Format seconds to human readable duration
 *
 * @param {number} seconds Total seconds
 * @return {string} Formatted duration
 */
export const formatDuration = (seconds) => {
	if (!seconds || seconds === 0) return '-';

	const mins = Math.floor(seconds / 60);
	const secs = seconds % 60;

	if (mins === 0) {
		return `${secs}s`;
	}

	return `${mins}m ${secs}s`;
};

/**
 * Format MySQL datetime to localized date string
 *
 * @param {string} dateStr MySQL datetime string
 * @param {boolean} includeTime Whether to include time
 * @return {string} Formatted date
 */
export const formatDate = (dateStr, includeTime = true) => {
	if (!dateStr) return '-';

	// Normalize MySQL datetime to ISO format.
	// WordPress stores dates via current_time('mysql') in the site's local
	// timezone, so we must NOT append 'Z' (which would mark them as UTC and
	// cause an offset equal to the site's UTC difference).
	let normalizedDate = dateStr;
	if (!dateStr.includes('T')) {
		normalizedDate = dateStr.replace(' ', 'T');
	}

	const date = new Date(normalizedDate);
	if (isNaN(date.getTime())) return '-';

	const options = {
		month: 'short',
		day: 'numeric',
		year: 'numeric',
	};

	if (includeTime) {
		options.hour = '2-digit';
		options.minute = '2-digit';
	}

	return date.toLocaleDateString(undefined, options);
};
