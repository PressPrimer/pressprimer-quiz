/**
 * Tour Session State
 *
 * The pending-advance marker. Every step change is marked, and so is a step
 * completed on a screen that reloads or redirects right after (the question
 * editor redirects a second after saving, the bank editor at once): the
 * admin can click through to another screen before the request that stores
 * the new step and its run fields lands, or that request can be lost. The
 * marker carries both, so that the next page load can recognize the stale
 * state and move on.
 *
 * The run's records (bank, questions, quiz, page, attempt) live on the
 * server, which validates them; only these markers live in session storage:
 * the pending advance, the message the next step shows for the last one,
 * the step the admin had to travel to (its checklist keeps the way there),
 * the AI step a switch to writing a question left (Back returns there), and
 * whether a phone-sized screen has hidden the tour for this visit.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

const ADVANCE_PENDING_KEY = 'pressprimerQuizSetupAdvancePending';
const JUST_DONE_KEY = 'pressprimerQuizSetupJustDone';
const TRAVELED_KEY = 'pressprimerQuizSetupTraveled';
const PHONE_HIDDEN_KEY = 'pressprimerQuizSetupPhoneHidden';
const SWITCHED_FROM_KEY = 'pressprimerQuizSetupSwitchedFrom';

// Consumed at most once per page load; the memo keeps the answer stable
// for later callers after the marker is removed.
let advancePendingMemo;

/**
 * Mark an advance as pending
 *
 * @param {string}      from Step id the advance leaves.
 * @param {string}      to   Step id it lands on.
 * @param {Object|null} run  Run fields the advance recorded (the bank it made).
 */
export const writeAdvancePending = (from, to, run = null) => {
	try {
		window.sessionStorage.setItem(ADVANCE_PENDING_KEY, JSON.stringify({ from, to, run: run || null }));
	} catch (e) {
		// Session storage unavailable: reconciliation just won't run.
	}
};

/**
 * Consume the pending-advance marker (one-shot)
 *
 * Cleared on first read, so it only influences the page load that follows
 * the advance: going Back to that step later is never overridden.
 *
 * @return {{from: string, to: string, run: Object|null}|null} The pending advance, or null.
 */
export const consumeAdvancePending = () => {
	if (undefined === advancePendingMemo) {
		advancePendingMemo = null;

		try {
			const parsed = JSON.parse(window.sessionStorage.getItem(ADVANCE_PENDING_KEY) || 'null');
			window.sessionStorage.removeItem(ADVANCE_PENDING_KEY);

			if (parsed && typeof parsed.from === 'string' && typeof parsed.to === 'string') {
				advancePendingMemo = {
					from: parsed.from,
					to: parsed.to,
					run: parsed.run && typeof parsed.run === 'object' && !Array.isArray(parsed.run) ? parsed.run : null,
				};
			}
		} catch (e) {
			// Unreadable marker: nothing pending.
		}
	}

	return advancePendingMemo;
};

/**
 * Keep the message for the step just completed, for the next page load
 *
 * The next step shows it ("Question saved."), so the admin sees their
 * action landed even when the screen changed.
 *
 * @param {string} to   Step id the message belongs on.
 * @param {string} text Message.
 */
export const writeJustDone = (to, text) => {
	try {
		window.sessionStorage.setItem(JUST_DONE_KEY, JSON.stringify({ to, text }));
	} catch (e) {
		// Session storage unavailable: the message just won't show.
	}
};

/**
 * Consume the just-completed message (one-shot)
 *
 * @param {string} stepId The step this page load shows.
 * @return {string} Message, or '' when there's none for this step.
 */
export const consumeJustDone = (stepId) => {
	try {
		const parsed = JSON.parse(window.sessionStorage.getItem(JUST_DONE_KEY) || 'null');
		window.sessionStorage.removeItem(JUST_DONE_KEY);

		return parsed && parsed.to === stepId && typeof parsed.text === 'string' ? parsed.text : '';
	} catch (e) {
		return '';
	}
};

/**
 * Remember that a step started on another screen
 *
 * Its checklist then keeps the way there (ticked) on the step's own
 * screen, which is a new page load.
 *
 * @param {string} stepId Step id.
 */
export const markTraveled = (stepId) => {
	try {
		window.sessionStorage.setItem(TRAVELED_KEY, stepId);
	} catch (e) {
		// Session storage unavailable: the way there just isn't kept.
	}
};

/**
 * Whether a step started on another screen
 *
 * @param {string} stepId Step id.
 * @return {boolean} True when it did.
 */
export const hasTraveled = (stepId) => {
	try {
		return window.sessionStorage.getItem(TRAVELED_KEY) === stepId;
	} catch (e) {
		return false;
	}
};

/**
 * Remember the step and path a switch to writing a question left
 *
 * @param {string} stepId Step id.
 * @param {string} path   TOUR_PATH value.
 */
export const writeSwitchedFrom = (stepId, path) => {
	try {
		window.sessionStorage.setItem(SWITCHED_FROM_KEY, JSON.stringify({ stepId, path }));
	} catch (e) {
		// Session storage unavailable: Back falls back to the run's records.
	}
};

/**
 * The step and path a switch to writing a question left
 *
 * @return {{stepId: string, path: string}|null} Or null when there's none.
 */
export const readSwitchedFrom = () => {
	try {
		const parsed = JSON.parse(window.sessionStorage.getItem(SWITCHED_FROM_KEY) || 'null');
		return parsed && typeof parsed.stepId === 'string' && typeof parsed.path === 'string' ? parsed : null;
	} catch (e) {
		return null;
	}
};

/**
 * Hide the tour on phone-sized screens for the rest of this visit
 */
export const hidePhoneTour = () => {
	try {
		window.sessionStorage.setItem(PHONE_HIDDEN_KEY, '1');
	} catch (e) {
		// Session storage unavailable: it shows again on the next page.
	}
};

/**
 * Whether the tour is hidden on phone-sized screens for this visit
 *
 * @return {boolean} True when it is.
 */
export const isPhoneTourHidden = () => {
	try {
		return '1' === window.sessionStorage.getItem(PHONE_HIDDEN_KEY);
	} catch (e) {
		return false;
	}
};

/**
 * Forget the markers (called whenever a tour starts fresh)
 */
export const clearSetupSession = () => {
	try {
		window.sessionStorage.removeItem(ADVANCE_PENDING_KEY);
		window.sessionStorage.removeItem(JUST_DONE_KEY);
		window.sessionStorage.removeItem(TRAVELED_KEY);
		window.sessionStorage.removeItem(SWITCHED_FROM_KEY);
	} catch (e) {
		// Nothing to clear.
	}
	advancePendingMemo = null;
};
