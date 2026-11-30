/**
 * useOnboarding Hook
 *
 * Tour state across the page loads the admin makes: the current step (by
 * id) and the run's records, persisted over admin-ajax. The tour never
 * changes the page itself: a step on another screen shows the way there.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useCallback, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { message } from 'antd';
import {
	TOUR_PATH,
	getAdjacentStepId,
	getPath,
	getStepById,
	getStepNumber,
	getTotalSteps,
	getUsableStepId,
	isAiPath,
} from '../tourSteps';
import {
	clearSetupSession,
	consumeAdvancePending,
	consumeJustDone,
	readSwitchedFrom,
	writeAdvancePending,
	writeJustDone,
	writeSwitchedFrom,
} from '../setupSession';

/**
 * Send a progress update
 *
 * keepalive lets the request finish while the page navigates or reloads.
 *
 * @param {Object} initialData Localized data (nonce, ajaxUrl).
 * @param {string} action      start, progress, complete, skip, resume or reset.
 * @param {Object} extra       Extra fields (step_id, run, permanent).
 * @return {Promise} Fetch promise (never rejects).
 */
const sendProgress = (initialData, action, extra = {}) => {
	const formData = new FormData();
	formData.append('action', 'pressprimer_quiz_onboarding_progress');
	formData.append('onboarding_action', action);
	formData.append('nonce', initialData.nonce || '');

	Object.entries(extra).forEach(([key, value]) => {
		formData.append(key, value);
	});

	return fetch(initialData.ajaxUrl || '/wp-admin/admin-ajax.php', {
		method: 'POST',
		body: formData,
		credentials: 'same-origin',
		keepalive: true,
	}).catch(() => {
		// Silently fail - progress is best-effort
	});
};

// The reconciliation heal is sent at most once per page load.
let healSent = false;

/**
 * Tell the page the tour closed, with where it stood (a relaunch continues
 * from there)
 *
 * @param {string} stepId Step id.
 * @param {Object} run    Run record.
 */
const announceClosed = (stepId, run) => {
	document.dispatchEvent(new window.CustomEvent('ppq-onboarding-closed', { detail: { step_id: stepId, run } }));
};

/**
 * The step to start this page load on
 *
 * When the previous page marked an advance pending and the server still
 * reports the step it left, the advance wins: the page load beat the
 * request that stored it, so it's sent again. A step whose records have
 * gone (the admin deleted the quiz) returns to the step that makes them.
 *
 * @param {Object} initialData Localized data.
 * @return {{stepId: string, run: Object}} The step and the run to start with.
 */
const getInitialStep = (initialData) => {
	const state = initialData.state || {};
	let run = state.run || {};
	let stepId = state.step_id || 'welcome';
	let heal = false;

	// Always consume: the marker only ever affects the next page load.
	const pending = consumeAdvancePending();

	// On the path the advance leads to: a path switch carries it in its run.
	if (pending && pending.from === stepId && getStepNumber(pending.to, getPath({ ...run, ...(pending.run || {}) }))) {
		stepId = pending.to;
		heal = true;
	}

	// The run fields the advance recorded may not have reached the server
	// either: apply them here and send them again.
	if (pending && pending.to === stepId && pending.run) {
		run = { ...run, ...pending.run };
		heal = true;
	}

	// A step this path doesn't have (or doesn't have yet) starts over.
	if (!getStepNumber(stepId, getPath(run))) {
		return { stepId: 'welcome', run };
	}

	const usable = getUsableStepId(stepId, run);
	if (usable !== stepId) {
		stepId = usable;
		heal = true;
	}

	if (heal && !healSent) {
		healSent = true;
		const extra = { step_id: stepId };
		if (pending && pending.run) {
			extra.run = JSON.stringify(pending.run);
		}
		sendProgress(initialData, 'progress', extra);
	}

	return { stepId, run };
};

/**
 * useOnboarding Hook
 *
 * @param {Object} initialData Initial data from PHP (pressprimerQuizOnboardingData)
 * @return {Object} Onboarding state and actions
 */
const useOnboarding = (initialData = {}) => {
	const [initial] = useState(() => getInitialStep(initialData));
	const [isActive, setIsActive] = useState(initialData.state?.should_show || false);
	const [run, setRun] = useState(initial.run);
	const [stepId, setStepId] = useState(initial.stepId);
	// The message for the step just completed ("Question saved.").
	const [justDone, setJustDone] = useState(() => consumeJustDone(initial.stepId));
	// Relaunched where the admin left off: the step shows "Welcome back",
	// with a way to start over, until the tour moves on.
	const [resumedStepId, setResumedStepId] = useState(initialData.resumed ? initial.stepId : '');

	const path = getPath(run);
	const step = getStepById(stepId);

	// The step on screen, for goTo's marker (goTo outlives renders).
	const stepIdRef = useRef(stepId);
	stepIdRef.current = stepId;

	/**
	 * Move to a step, storing it (and any run fields)
	 *
	 * The page stays put: a step on another screen shows the way there. The
	 * move is also marked pending for the next page load, because the admin
	 * may click through before the request that stores it lands (or it's
	 * lost): the marker still lands them on the step.
	 *
	 * @param {string}      targetId   Step id.
	 * @param {string}      action     'start' or 'progress'.
	 * @param {Object|null} runChanges Run fields to merge (or the fresh run on start).
	 * @param {Object}      baseRun    Run the changes merge into.
	 * @param {string}      message    Message for the target step ('' for none).
	 */
	const goTo = useCallback((targetId, action, runChanges, baseRun, doneText = '') => {
		const nextRun = runChanges ? { ...baseRun, ...runChanges } : baseRun;

		setRun(nextRun);
		setStepId(targetId);
		setJustDone(doneText);
		setResumedStepId('');

		writeAdvancePending(stepIdRef.current, targetId, runChanges);

		const extra = { step_id: targetId };
		if (runChanges) {
			extra.run = JSON.stringify(runChanges);
		}

		sendProgress(initialData, action, extra);
	}, [initialData]);

	/**
	 * Complete the tour
	 */
	const completeTour = useCallback(() => {
		setIsActive(false);
		clearSetupSession();
		sendProgress(initialData, 'complete');
		announceClosed('complete', {});
	}, [initialData]);

	/**
	 * Start the build (from the welcome modal): a fresh run on a path
	 *
	 * @param {string} startPath TOUR_PATH value.
	 */
	const startTour = useCallback((startPath = TOUR_PATH.MANUAL) => {
		// A fresh run must never reconcile against a previous one.
		clearSetupSession();

		const freshRun = { path: startPath };
		const firstId = getAdjacentStepId('welcome', startPath, 1) || 'complete';

		goTo(firstId, 'start', freshRun, {});
	}, [goTo]);

	/**
	 * Go to the next step (the last one completes the tour)
	 */
	const nextStep = useCallback(() => {
		const nextId = getAdjacentStepId(stepId, path, 1);

		if (!nextId) {
			completeTour();
			return;
		}

		goTo(nextId, 'progress', null, run);
	}, [stepId, path, run, goTo, completeTour]);

	/**
	 * Go to the previous step
	 *
	 * After "Write a question myself instead", Back returns to the AI step
	 * it left (connecting a provider, or generating), not to the welcome.
	 */
	const prevStep = useCallback(() => {
		if ('write-question' === stepId && TOUR_PATH.MANUAL === path) {
			const from = readSwitchedFrom();
			if (from && isAiPath(from.path) && getStepNumber(from.stepId, from.path)) {
				goTo(from.stepId, 'progress', { path: from.path }, run);
				return;
			}
			// Without the marker (another session), a run with a bank came
			// from generating.
			if (run.bank_id) {
				goTo('generate', 'progress', { path: TOUR_PATH.AI }, run);
				return;
			}
		}

		const prevId = getAdjacentStepId(stepId, path, -1);

		if (prevId) {
			goTo(prevId, 'progress', null, run);
		}
	}, [stepId, path, run, goTo]);

	/**
	 * Advance because the step's real action happened
	 *
	 * @param {Object|null} runChanges Run fields the action produced.
	 * @param {string|null} to         A later step to jump to (default: the next).
	 * @param {string}      message    Message for the step it lands on.
	 */
	const advance = useCallback((runChanges = null, to = null, doneText = '') => {
		const nextId = to && getStepNumber(to, path) ? to : getAdjacentStepId(stepId, path, 1);

		if (!nextId) {
			completeTour();
			return;
		}

		goTo(nextId, 'progress', runChanges, run, doneText);

		// The screen reloads or redirects (the editor's own move): the
		// message must survive it.
		if (step && step.reloadsAfterAdvance && doneText) {
			writeJustDone(nextId, doneText);
		}
	}, [step, stepId, path, run, goTo, completeTour]);

	/**
	 * Switch question paths (the AI path's "Write one instead")
	 *
	 * @param {string} newPath TOUR_PATH value.
	 * @param {string} to      Step id on the new path.
	 */
	const switchPath = useCallback((newPath, to) => {
		if (!getStepNumber(to, newPath)) {
			return;
		}

		writeSwitchedFrom(stepId, path);
		goTo(to, 'progress', { path: newPath }, run);
	}, [stepId, path, run, goTo]);

	/**
	 * Keep run fields without moving
	 *
	 * @param {Object} runChanges Run fields to merge.
	 */
	const recordRun = useCallback((runChanges) => {
		setRun((current) => ({ ...current, ...runChanges }));
		sendProgress(initialData, 'progress', { run: JSON.stringify(runChanges) });
	}, [initialData]);

	/**
	 * Close the tour (the X, "Maybe later", Escape)
	 *
	 * It doesn't reopen by itself; the step and run are kept, so relaunching
	 * from Quick Actions continues here. A short message says so.
	 *
	 * @param {boolean} permanent "Don't show this again".
	 */
	const skipTour = useCallback((permanent = false) => {
		setIsActive(false);
		sendProgress(initialData, 'skip', { permanent: permanent ? '1' : '' });
		announceClosed(stepIdRef.current, run);

		let text = __('Setup tour closed. You can pick it up again from Quick Actions on the Dashboard.', 'pressprimer-quiz');
		if (permanent) {
			text = __("The setup tour won't open by itself again. You can still start it from Quick Actions on the Dashboard.", 'pressprimer-quiz');
		} else if ('welcome' === stepIdRef.current) {
			text = __('Setup tour closed. You can start it any time from Quick Actions on the Dashboard.', 'pressprimer-quiz');
		}
		message.info(text);
	}, [initialData, run]);

	/**
	 * Close the tour
	 */
	const closeTour = useCallback(() => {
		skipTour(false);
	}, [skipTour]);

	/**
	 * Start over from the welcome, with a fresh run (from "Welcome back")
	 *
	 * What the earlier run made stays on the site.
	 */
	const restartTour = useCallback(() => {
		clearSetupSession();
		setRun({});
		setStepId('welcome');
		setJustDone('');
		setResumedStepId('');
		sendProgress(initialData, 'reset');
	}, [initialData]);

	/**
	 * Hide the message for the step just completed
	 */
	const clearJustDone = useCallback(() => setJustDone(''), []);

	return {
		// State
		isActive,
		step,
		stepId,
		run,
		path,
		justDone,
		resumed: !!resumedStepId && resumedStepId === stepId,
		stepNumber: getStepNumber(stepId, path),
		totalSteps: getTotalSteps(path),
		prevStepId: getAdjacentStepId(stepId, path, -1),

		// Actions
		startTour,
		nextStep,
		prevStep,
		advance,
		switchPath,
		recordRun,
		skipTour,
		completeTour,
		closeTour,
		restartTour,
		clearJustDone,
	};
};

export default useOnboarding;
