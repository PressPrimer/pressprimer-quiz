/**
 * Onboarding Component
 *
 * The tour engine: renders the current step (a modal, or a spotlight card),
 * follows the step's checklist as the admin works, advances when the step's
 * real action happens (an editor event), and steps aside while the screen's
 * own modal is open. It never changes the page: a step on another screen
 * starts its checklist with the way there (the admin menu, then Add New),
 * framed on the real links. On phone-sized screens it waits for a computer.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import useOnboarding from '../hooks/useOnboarding';
import { contentSignature, findTarget, getOpenModalWraps, scrollIntoComfortableView } from '../dom';
import {
	STEP_TYPE,
	TOUR_PATH,
	getRouteTasks,
	getStepById,
	getStepContent,
	getTaskSelector,
	isOnCorrectPage,
	resolveText,
} from '../tourSteps';
import { hasTraveled, hidePhoneTour, isPhoneTourHidden, markTraveled } from '../setupSession';
import WelcomeModal from './WelcomeModal';
import PageModal from './PageModal';
import CompletionModal from './CompletionModal';
import Spotlight from './Spotlight';
import Tooltip from './Tooltip';
import PausedCard from './PausedCard';

/**
 * How often the checklist reads the screen, and how long the tour waits for
 * any target before docking its tooltip (ms)
 */
const POLL_INTERVAL = 250;
const RESOLVE_LIMIT = 4000;

/**
 * How long the tour stays hidden waiting for a reload after an advance (ms)
 */
const RELOAD_GRACE = 4000;

/**
 * How long a modal step waits after an advance, so the screen's own
 * confirmation shows first (ms)
 */
const MODAL_DELAY = 900;

/**
 * How long a clicked checklist row keeps the spotlight (ms)
 */
const PIN_MS = 3000;

/**
 * How long after the last keystroke or paste a text task keeps the
 * spotlight (ms)
 */
const SETTLE_MS = 2000;

/**
 * How long a step must be off its screen before its card keeps the way
 * there once the admin arrives (ms). An editor that changes its own address
 * after saving doesn't count.
 */
const TRAVEL_MS = 1200;

/**
 * Screens this narrow get WordPress's phone layout (the admin menu behind
 * a button): the tour waits for a computer
 */
const PHONE_QUERY = '(max-width: 782px)';

/**
 * Whether the screen is phone-sized, following rotation and resizing
 *
 * @return {boolean} True on a phone-sized screen.
 */
const usePhone = () => {
	const [phone, setPhone] = useState(() => !!window.matchMedia && window.matchMedia(PHONE_QUERY).matches);

	useEffect(() => {
		if (!window.matchMedia) {
			return undefined;
		}

		const query = window.matchMedia(PHONE_QUERY);
		const onChange = () => setPhone(query.matches);
		query.addEventListener('change', onChange);
		onChange();

		return () => query.removeEventListener('change', onChange);
	}, []);

	return phone;
};

/**
 * Whether the admin is typing inside an element: focus is in a text field
 * or an editor frame (TinyMCE edits in an iframe) within it. Radios,
 * checkboxes, selects and buttons don't count.
 *
 * @param {Element|null} element Element.
 * @return {boolean} True when they're typing in it.
 */
const isTypingIn = (element) => {
	const active = element ? element.ownerDocument.activeElement : null;
	if (!active || !element.contains(active)) {
		return false;
	}

	if ('IFRAME' === active.tagName || 'TEXTAREA' === active.tagName || active.isContentEditable) {
		return true;
	}

	return 'INPUT' === active.tagName && ['text', 'search', 'email', 'url', 'number', ''].includes(active.type) && !active.closest('.ant-select');
};

/**
 * Which screen modal is open
 *
 * @param {Object|null} step Current step.
 * @return {string} 'none'; 'step' when only the step's own modal is open
 *     (the tour guides inside it); 'other' when another one is (the tour
 *     steps aside).
 */
const getScreenModalState = (step) => {
	const wraps = getOpenModalWraps();
	if (!wraps.length) {
		return 'none';
	}

	return step && step.modal && wraps.every((wrap) => wrap.closest(step.modal)) ? 'step' : 'other';
};

/**
 * Onboarding Component
 *
 * @param {Object} props             Component props
 * @param {Object} props.initialData Initial data from PHP
 */
const Onboarding = ({ initialData = {} }) => {
	const tour = useOnboarding(initialData);
	const {
		isActive,
		step,
		stepId,
		stepNumber,
		totalSteps,
		prevStepId,
		run,
		justDone,
		resumed,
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
	} = tour;

	const phone = usePhone();
	// "Got it" or X on a phone hides the tour for the rest of the visit.
	const [phoneHidden, setPhoneHidden] = useState(isPhoneTourHidden);
	const hideOnPhone = () => {
		hidePhoneTour();
		setPhoneHidden(true);
	};

	// The screen's modals: 'none', 'step' (the step's own, which the tour
	// guides inside) or 'other' (the tour steps aside).
	const [screenModal, setScreenModal] = useState('none');

	// Whether the step's work already exists (they came back with Back).
	const [stepComplete, setStepComplete] = useState(false);

	// After an advance on a screen that reloads, the tour stays hidden until
	// the reload, so the next step renders once, after it.
	const [awaitingReload, setAwaitingReload] = useState(false);

	// The checklist as last read, and the selector the spotlight points at:
	// undefined while still looking, null when nothing appeared in time.
	const [tasks, setTasks] = useState([]);
	const [targetSelector, setTargetSelector] = useState(undefined);

	// A modal step that follows an advance waits a moment.
	const [modalHeld, setModalHeld] = useState(false);

	// A warning the screen raised for this step (a refused key).
	const [stepAlert, setStepAlert] = useState('');

	const sticky = useRef({});
	// Rows that appear only when needed (showIf), once they have.
	const shown = useRef({});
	// The checklist's task definitions as last read: the way there, if
	// any, then the step's own rows.
	const taskDefs = useRef([]);
	// When the step was first seen off its screen on this page.
	const offSince = useRef(null);
	const pinned = useRef(null);
	// Text tasks: what was in the field and when it last changed, and the
	// ones the spotlight has moved on from (it doesn't go back to them).
	const typed = useRef({});
	const released = useRef({});
	// The tasks already done when the step first read the screen.
	const doneAtStart = useRef(null);
	const previousStep = useRef(stepId);
	// The step was left because its real action happened (not Next or Back).
	const advancedByAction = useRef(false);
	// The admin moved with the tour's own buttons: focus goes to the new card.
	const focusCard = useRef(false);
	const onCardFocused = useCallback(() => {
		focusCard.current = false;
	}, []);

	/**
	 * Wrap a tour button's handler so the next card takes focus
	 *
	 * @param {Function} handler Handler.
	 * @return {Function} Wrapped handler.
	 */
	const viaCard = (handler) => (...args) => {
		focusCard.current = true;
		return handler(...args);
	};

	const isSpotlight = !!step && step.type === STEP_TYPE.SPOTLIGHT;
	const onStepScreen = isOnCorrectPage(step, run);
	const guiding = isActive && isSpotlight && !phone;
	const showingSpotlight = guiding && !awaitingReload && 'other' !== screenModal;

	/**
	 * A new step: a fresh checklist, and a beat before a modal that follows
	 * the admin's action (so the screen's own confirmation shows first)
	 */
	useEffect(() => {
		if (previousStep.current === stepId) {
			return;
		}

		previousStep.current = stepId;
		sticky.current = {};
		shown.current = {};
		taskDefs.current = [];
		offSince.current = null;
		pinned.current = null;
		typed.current = {};
		released.current = {};
		doneAtStart.current = null;
		setStepComplete(false);
		setTasks([]);
		setTargetSelector(undefined);
		setStepAlert('');
		setModalHeld(!!step && STEP_TYPE.MODAL === step.type && advancedByAction.current);
		advancedByAction.current = false;

		// A new card the admin didn't move to with its buttons (their own
		// action moved the tour on) doesn't take focus: it's announced.
		if (isActive && step && STEP_TYPE.SPOTLIGHT === step.type && !focusCard.current) {
			speak(
				sprintf(
					/* translators: 1: step number, 2: number of steps, 3: the step's title */
					__('Setup tour, step %1$d of %2$d: %3$s', 'pressprimer-quiz'),
					stepNumber,
					totalSteps,
					step.title
				)
			);
		}
		// Announce on step changes only.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [stepId, step]);

	/**
	 * Release a held modal
	 */
	useEffect(() => {
		if (!modalHeld) {
			return undefined;
		}

		const timer = setTimeout(() => setModalHeld(false), MODAL_DELAY);
		return () => clearTimeout(timer);
	}, [modalHeld]);

	/**
	 * Mark the page while a spotlight shows (the screen's toasts and menus
	 * rise above the dimmed layer)
	 */
	useEffect(() => {
		document.body.classList.toggle('ppq-tour-spotlight', showingSpotlight);
		return () => document.body.classList.remove('ppq-tour-spotlight');
	}, [showingSpotlight]);

	/**
	 * Watch the screen's modals: guide inside the step's own, step aside
	 * for any other
	 */
	useEffect(() => {
		if (!guiding) {
			setScreenModal('none');
			return undefined;
		}

		const check = () => setScreenModal(getScreenModalState(step));
		const interval = setInterval(check, 300);
		check();

		return () => clearInterval(interval);
	}, [guiding, step]);

	/**
	 * Advance when the step's real action happens
	 *
	 * The editors fire their events on document.
	 */
	useEffect(() => {
		if (!isActive || !step || !step.advanceOn) {
			return undefined;
		}

		const listeners = step.advanceOn.map((def) => {
			const onEvent = (e) => {
				const detail = e.detail || {};
				const changes = def.record ? def.record(detail, run) : null;
				const merged = changes ? { ...run, ...changes } : run;

				if (def.when && !def.when(detail, merged)) {
					if (changes) {
						recordRun(changes);
					}
					return;
				}

				if (step.reloadsAfterAdvance) {
					setAwaitingReload(true);
					// If the reload never comes, show the tour again.
					setTimeout(() => setAwaitingReload(false), RELOAD_GRACE);
				}

				const message = !def.to && step.doneMessage ? step.doneMessage(detail) : '';
				advancedByAction.current = true;
				advance(changes, def.to || null, message);
			};

			document.addEventListener(def.event, onEvent);
			return [def.event, onEvent];
		});

		return () => listeners.forEach(([event, handler]) => document.removeEventListener(event, handler));
	}, [isActive, step, run, advance, recordRun]);

	/**
	 * Warnings the screen raises for the step (alertOn)
	 */
	useEffect(() => {
		if (!isActive || !step || !step.alertOn) {
			return undefined;
		}

		const listeners = step.alertOn.map((def) => {
			const onEvent = () => setStepAlert(def.text);
			document.addEventListener(def.event, onEvent);
			return [def.event, onEvent];
		});

		return () => listeners.forEach(([event, handler]) => document.removeEventListener(event, handler));
	}, [isActive, step]);

	/**
	 * Read the checklist and choose the spotlight's target
	 *
	 * Off the step's screen, the checklist starts with the way there (the
	 * admin menu item, then what to click), and the step's own rows wait.
	 * The way stays on the list, ticked, once the admin arrives. The
	 * spotlight follows the first task not yet done. A text task the admin
	 * is still typing in keeps it (holdWhileTyping) until they stop for
	 * SETTLE_MS, so the frame doesn't leave the question while they write
	 * it, and does move on after a paste; its tick shows straight away.
	 * While the step's own modal is open, the tasks before the modal's count
	 * as done. Polls, because the React screens mount after the page loads.
	 */
	useEffect(() => {
		if (!guiding) {
			return undefined;
		}

		const startedAt = Date.now();

		/**
		 * Whether the admin is still typing in a text task's field
		 *
		 * @param {Object} task Task.
		 * @return {boolean} True while focused there and changed lately.
		 */
		const stillTyping = (task) => {
			const element = findTarget(getTaskSelector(task, run));
			const signature = contentSignature(element);
			const last = typed.current[task.id];

			if (!last || last.signature !== signature) {
				// The first read is a baseline, not a keystroke.
				typed.current[task.id] = { signature, at: last ? Date.now() : 0 };
			}

			return isTypingIn(element) && Date.now() - typed.current[task.id].at < SETTLE_MS;
		};

		const read = () => {
			let activeIndex = -1;
			const here = isOnCorrectPage(step, run);
			const inStepModal = here && 'step' === getScreenModalState(step);

			// Off the step's screen long enough to be travelling there (not
			// an editor swapping its own address): keep the way once there.
			if (here) {
				offSince.current = null;
			} else if (null === offSince.current) {
				offSince.current = Date.now();
			} else if (Date.now() - offSince.current > TRAVEL_MS) {
				markTraveled(step.id);
			}

			const ownTasks = (step.tasks || []).filter((task) => {
				if (!task.showIf || shown.current[task.id]) {
					return true;
				}
				if (here && task.showIf(run)) {
					shown.current[task.id] = true;
					return true;
				}
				return false;
			});
			const stepTasks = [...(!here || hasTraveled(step.id) ? getRouteTasks(step, run) : []), ...ownTasks];
			const firstModalTask = stepTasks.findIndex((task) => task.inModal);
			taskDefs.current = stepTasks;

			const rows = stepTasks.map((task, index) => {
				let done;
				if (!here && !task.route) {
					// The step's own rows wait for its screen.
					done = false;
				} else if (task.inModal) {
					done = inStepModal && (!!sticky.current[task.id] || (typeof task.done === 'function' && !!task.done(run)));
				} else if (inStepModal && index < firstModalTask) {
					// The modal is open: what opened it is done.
					done = true;
				} else {
					// A task without a check is never done (it's the step's action).
					done = !!sticky.current[task.id] || (typeof task.done === 'function' && !!task.done(run));
				}

				if (done && task.sticky) {
					sticky.current[task.id] = true;
				}

				// Read on every poll, done or not, so the first keystroke
				// counts as one.
				const typing = here && !!task.holdWhileTyping && stillTyping(task);
				const holding = done && typing && !released.current[task.id];
				if (done && !holding && task.holdWhileTyping) {
					released.current[task.id] = true;
				}

				if (-1 === activeIndex && !(done && !holding)) {
					activeIndex = index;
				}

				return { id: task.id, label: resolveText(task.label, run), hint: resolveText(task.hint, run), done, active: false };
			});

			setStepComplete(!!step.complete && !!step.complete(run));

			if (activeIndex >= 0) {
				rows[activeIndex].active = true;
			}

			// The last step's message gives way once the admin does
			// something new here.
			const doneIds = rows.filter((row) => row.done).map((row) => row.id);
			if (null === doneAtStart.current) {
				doneAtStart.current = doneIds;
			} else if (doneIds.some((id) => !doneAtStart.current.includes(id))) {
				clearJustDone();
			}

			setTasks((current) =>
				JSON.stringify(current) === JSON.stringify(rows) ? current : rows
			);

			// The target: a clicked row for a moment, else the active task's,
			// else the step's, else its fallback.
			const pin = pinned.current && pinned.current.until > Date.now() ? stepTasks.find((task) => task.id === pinned.current.id) : null;
			// With every task done, the frame stays on the last one's target.
			const activeTask = pin || stepTasks[activeIndex] || stepTasks[stepTasks.length - 1];
			const candidates = [
				activeTask && activeTask.targetFor ? activeTask.targetFor(run) : '',
				activeTask ? getTaskSelector(activeTask, run) : '',
				step.selector,
				step.fallbackSelector,
			].filter(Boolean);

			const found = candidates.find((selector) => findTarget(selector));

			if (found) {
				setTargetSelector(found);
			} else if (Date.now() - startedAt > RESOLVE_LIMIT) {
				setTargetSelector(null);
			}
		};

		const interval = setInterval(read, POLL_INTERVAL);
		read();

		return () => clearInterval(interval);
	}, [guiding, step, run, clearJustDone]);

	/**
	 * Point at a checklist row's target for a moment
	 *
	 * @param {string} taskId Task id.
	 */
	const onTaskClick = (taskId) => {
		const task = taskDefs.current.find((item) => item.id === taskId);
		const element = task ? findTarget((task.targetFor && task.targetFor(run)) || getTaskSelector(task, run)) : null;

		if (!element) {
			return;
		}

		pinned.current = { id: taskId, until: Date.now() + PIN_MS };
		scrollIntoComfortableView(element);
	};

	if (!isActive || !step || awaitingReload) {
		return null;
	}

	// Phone-sized screens: the welcome says the tour waits for a computer,
	// and a tour in progress shows where it stands. Nothing is skipped. The
	// finish is a modal that fits.
	if (phone && 'complete' !== step.id) {
		if (phoneHidden) {
			return null;
		}

		if ('welcome' === step.id) {
			return <WelcomeModal title={step.title} phone onHide={hideOnPhone} />;
		}

		return (
			<PausedCard
				title={step.title}
				currentStep={stepNumber}
				totalSteps={totalSteps}
				pluginName={initialData.pluginName || 'PressPrimer Quiz'}
				onClose={hideOnPhone}
			/>
		);
	}

	// Welcome
	if ('welcome' === step.id) {
		const ai = initialData.ai || {};

		return (
			<WelcomeModal
				title={step.title}
				path={ai.enabled ? TOUR_PATH.AI : TOUR_PATH.MANUAL}
				provider={ai.provider || ''}
				onStart={viaCard((path) => startTour(path))}
				// Without a key, an admin who has one can connect it first.
				onSetUpAi={!ai.enabled && ai.canSetUp ? viaCard(() => startTour(TOUR_PATH.AI_KEY)) : null}
				onSkip={skipTour}
			/>
		);
	}

	if (modalHeld) {
		return null;
	}

	// Relaunched where they left off: "Welcome back", and a way to start over.
	const resumedNote = resumed ? { onStartOver: viaCard(restartTour) } : null;

	// The page step
	if ('page' === step.id) {
		return (
			<PageModal
				title={step.title}
				run={run}
				justDone={justDone}
				currentStep={stepNumber}
				totalSteps={totalSteps}
				onRecord={recordRun}
				onPrev={prevStepId ? viaCard(prevStep) : null}
				onNext={viaCard(nextStep)}
				onClose={closeTour}
				resumed={resumedNote}
			/>
		);
	}

	// Finish
	if ('complete' === step.id) {
		return <CompletionModal title={step.title} run={run} onComplete={completeTour} />;
	}

	if (!isSpotlight) {
		return null;
	}

	/**
	 * The step's way round, as a button: "Write a question myself instead"
	 * ("Write a question here instead" on the question editor)
	 *
	 * @return {Object|null} { label, onClick } or null.
	 */
	const getAltAction = () => {
		const alt = step.altAction;
		if (!alt) {
			return null;
		}

		if ('switch-path' !== alt.type) {
			return { label: alt.label, onClick: viaCard(nextStep) };
		}

		const here = isOnCorrectPage(getStepById(alt.to), { ...run, path: alt.path });

		return {
			label: here && alt.hereLabel ? alt.hereLabel : alt.label,
			onClick: viaCard(() => switchPath(alt.path, alt.to)),
		};
	};

	if ('other' === screenModal || undefined === targetSelector) {
		return null;
	}

	// Steps with a real action move on when it happens; Next shows only
	// when there's nothing to wait for, or it's done already (they came
	// back with Back).
	const canNext = !step.advanceOn || stepComplete;
	const onPrev = prevStepId ? viaCard(prevStep) : null;
	const alt = getAltAction();

	const stepTasks = taskDefs.current;
	const activeTask = stepTasks.find((task) => tasks.some((row) => row.id === task.id && row.active)) || stepTasks[stepTasks.length - 1];

	const review = !!(activeTask && activeTask.review);

	const renderTooltip = (frame, { offscreen, showMe }) => (
		<Tooltip
			frame={frame}
			targetKey={targetSelector || ''}
			compact={review}
			docked={review}
			offscreen={offscreen}
			onShowMe={showMe}
			title={step.title}
			content={getStepContent(step, run, onStepScreen)}
			tasks={tasks}
			justDone={justDone}
			resumed={resumedNote}
			position={(activeTask && activeTask.position) || step.position || 'bottom'}
			keepVisible={activeTask ? resolveText(activeTask.keepVisible, run) : ''}
			typeAt={activeTask ? resolveText(activeTask.typeAt, run) : ''}
			currentStep={stepNumber}
			totalSteps={totalSteps}
			autoNote={canNext ? '' : step.autoNote || ''}
			alert={stepAlert}
			altAction={alt}
			onTaskClick={onTaskClick}
			onPrev={onPrev}
			onNext={canNext ? viaCard(nextStep) : null}
			onClose={closeTour}
			focusOnShow={focusCard.current}
			onFocused={onCardFocused}
		/>
	);

	// Nothing to point at: the tooltip docks in a corner.
	if (!targetSelector) {
		return renderTooltip(null, { offscreen: false, showMe: () => {} });
	}

	return (
		<Spotlight selector={targetSelector} dim={!review} group={!!(activeTask && activeTask.group)}>
			{renderTooltip}
		</Spotlight>
	);
};

export default Onboarding;
