/**
 * Site dates
 *
 * Show stored times as WordPress does: on the site's clock, in the site's
 * date and time formats (Settings → General), not the browser's locale. The
 * time zone and formats come from WordPress's wp-date settings, as in School
 * and Enterprise (`src/utils/dates.js`, `src/common/dates.js`). Free stores
 * site-local times (current_time( 'mysql' )).
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { dateI18n, getDate, getSettings } from '@wordpress/date';

/**
 * Read a stored site-time datetime ("YYYY-MM-DD HH:MM:SS" or a "YYYY-MM-DD"
 * day, on the site's clock).
 *
 * @param {string|null} value MySQL datetime or date in the site's time zone.
 * @return {Date|null} The moment, or null when the value isn't a date.
 */
export const parseSiteDateTime = (value) => {
	if (!value) {
		return null;
	}

	const text = String(value).trim().replace(' ', 'T');
	const date = getDate(/^\d{4}-\d{2}-\d{2}$/.test(text) ? `${text}T00:00:00` : text);

	return !date || isNaN(date.getTime()) ? null : date;
};

/**
 * Format a stored site-time datetime in the site's date (and time) format.
 *
 * @param {string|null} value          MySQL datetime on the site's clock.
 * @param {Object}      [options]      Options.
 * @param {boolean}     [options.time] Include the time (default true).
 * @param {string}      [options.empty] What to show for no value (default an em dash).
 * @return {string} Display string; the raw value when it can't be read.
 */
export const formatSiteDateTime = (value, { time = true, empty = '—' } = {}) => {
	if (!value) {
		return empty;
	}

	const date = parseSiteDateTime(value);
	if (!date) {
		return String(value);
	}

	const { formats } = getSettings();

	return dateI18n(time ? `${formats.date} ${formats.time}` : formats.date, date);
};

/**
 * Format a stored site-time datetime with a PHP date format of the caller's
 * (a chart's short axis label, say), on the site's clock.
 *
 * @param {string|null} value  MySQL datetime or date on the site's clock.
 * @param {string}      format PHP date format, e.g. "M j".
 * @return {string} Display string, or '' when it can't be read.
 */
export const formatSiteDateAs = (value, format) => {
	const date = parseSiteDateTime(value);

	return date ? dateI18n(format, date) : '';
};
