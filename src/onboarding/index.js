/**
 * Onboarding Tour Entry Point
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { createRoot } from '@wordpress/element';
import { message } from 'antd';
import Onboarding from './components/Onboarding';
import { clearSetupSession } from './setupSession';
import './style.css';

// The tour's toasts ("Setup tour closed.") sit below the admin bar.
message.config({
	top: 50,
	duration: 5,
	maxCount: 3,
});

// Where the tour stood when it last closed on this page (a relaunch
// continues from there); until then, where the server says it stands.
let lastState = null;
document.addEventListener('ppq-onboarding-closed', (event) => {
	lastState = event.detail || null;
});

/**
 * Send a state change and wait for it
 *
 * @param {Object} data   Localized data (nonce, ajaxUrl).
 * @param {string} action resume or reset.
 */
const postAction = async (data, action) => {
	try {
		const formData = new FormData();
		formData.append('action', 'pressprimer_quiz_onboarding_progress');
		formData.append('onboarding_action', action);
		formData.append('nonce', data.nonce || '');

		await fetch(data.ajaxUrl || '/wp-admin/admin-ajax.php', {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
		});
	} catch (err) {
		// Best-effort: the tour still opens.
	}
};

/**
 * Get or create the onboarding container
 */
const getContainer = () => {
	let container = document.getElementById('ppq-onboarding-root');

	if (!container) {
		container = document.createElement('div');
		container.id = 'ppq-onboarding-root';
		document.body.appendChild(container);
	}

	return container;
};

// The tour's React root (created on first render, replaced on relaunch).
let root = null;

/**
 * Render the tour
 *
 * @param {Object} data Localized data to start from.
 * @param {*}      key  React key (a relaunch passes a fresh one).
 */
const renderTour = (data, key = 'tour') => {
	if (!root) {
		root = createRoot(getContainer());
	}

	root.render(<Onboarding initialData={data} key={key} />);
};

/**
 * Initialize the onboarding tour
 */
const initOnboarding = () => {
	// Get the onboarding data from PHP
	const onboardingData = window.pressprimerQuizOnboardingData || {};

	// Only render if onboarding should be shown
	if (!onboardingData.state?.should_show) {
		return;
	}

	renderTour(onboardingData);
};

// Initialize on DOM ready
if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initOnboarding);
} else {
	initOnboarding();
}

/**
 * Relaunch the tour (Quick Actions on the Dashboard)
 *
 * A tour closed partway continues where it stood, with the run it made
 * ("Welcome back", with Start over). A finished tour, or one never
 * started, opens at the welcome with a fresh run. (Before 3.2 this was
 * window.ppqLaunchOnboarding, called only by the Dashboard.)
 */
window.pressprimerQuizLaunchOnboarding = async () => {
	const onboardingData = window.pressprimerQuizOnboardingData || {};
	const state = lastState || onboardingData.state || {};
	const resume = !!state.step_id && !['welcome', 'complete'].includes(state.step_id);

	if (resume) {
		await postAction(onboardingData, 'resume');
	} else {
		// A fresh tour never reconciles against the previous run.
		clearSetupSession();
		await postAction(onboardingData, 'reset');
	}

	// Unmount the running tour first to ensure clean state.
	if (root) {
		root.unmount();
		root = null;
	}

	const launchData = {
		...onboardingData,
		resumed: resume,
		state: {
			...onboardingData.state,
			should_show: true,
			completed: false,
			skipped: false,
			...(resume
				? { step_id: state.step_id, run: state.run || {} }
				: { step_id: 'welcome', started: 0, run: {} }),
		},
	};

	// Small delay to ensure unmount completes
	setTimeout(() => {
		renderTour(launchData, Date.now());
	}, 50);
};
