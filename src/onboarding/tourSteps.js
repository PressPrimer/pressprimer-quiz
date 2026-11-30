/**
 * Onboarding Tour Steps Configuration
 *
 * The guided first-quiz build (3.2): the admin builds a real quiz in the
 * real screens. They make a question first (written by hand, or generated
 * into a new bank when an AI provider is set up), then a quiz around it, a
 * page for it, and an attempt of their own.
 *
 * Each step has:
 * - id: Step id. The server keeps the same list and rejects unknown ids.
 * - type: STEP_TYPE.MODAL (renders on any tour screen) or STEP_TYPE.SPOTLIGHT
 * - paths: The question paths the step belongs to (default: both)
 * - title, content: Copy. content may be ( run ) => string.
 * - routeContent: Copy while the admin is on another screen (default: content)
 * - route: ( run ) => { slug, label, entry }, how to reach the step's screen:
 *   the admin menu item (slug, label) and what to click there (entry, a task
 *   such as Add New). The tour never changes the page: off the step's screen,
 *   the checklist starts with these two rows, framed on the real links, and
 *   keeps them (ticked) once the admin gets there.
 * - selector: Spotlight target for the whole step; comma-separated alternatives
 * - fallbackSelector: Framed when neither a task's target nor the selector is shown
 * - position: Preferred tooltip side (top, bottom, left, right)
 * - tasks: The checklist, every row shown in order. Each { id, label,
 *   hint, selector, targetFor( run ), position, done( run ), sticky,
 *   holdWhileTyping, review, inModal }: the spotlight follows the first task
 *   not done, and the card shows that task's hint (how to do it). label and
 *   hint may be ( run ) => string. done() reads the screen; a task without
 *   it is an action the step's event completes. A sticky task stays done
 *   once it's done. targetFor gives a more precise target when the run knows
 *   one; selector may be ( run ) => selector ('' for none). holdWhileTyping
 *   keeps the spotlight on a text task while the admin
 *   is still typing in it. review: the admin reads the screen during the
 *   task, so nothing is dimmed and a compact card docks in the corner
 *   covering the least of it. inModal: the task is inside the step's modal.
 *   group: one frame around every match of the target (the run's rows).
 *   keepVisible: controls a docked card must not cover (the Correct buttons).
 *   typeAt: a text field whose first lines a docked card must not cover
 *   (where typing starts in a tall editor).
 *   showIf( run ): the row appears only while this holds, and stays once it
 *   has (Change Status to Published, for a draft).
 * - modal: Selector of the screen modal the inModal tasks live in (the
 *   template confirmation, the question picker). While it's open, the tasks
 *   before them count as done. Any other screen modal hides the tour.
 * - matches: ( URLSearchParams, run ) => boolean, the screen the step lives on.
 *   Handle both action=new and action=edit: the URL changes after a first save.
 * - requires: Run fields the step can't work without, and requiresStep, the
 *   step to return to when one is missing (the admin deleted it)
 * - advanceOn: [ { event, when, record, to } ], the editor events that
 *   complete the step. record( detail, run ) returns run fields to keep;
 *   when( detail, run ) decides whether the event completes the step
 *   (default: always); to jumps to a later step instead of the next one.
 *   The step has no Next button until one does, unless complete() says the
 *   admin already did it (they came back with Back).
 * - complete: ( run ) => boolean, the step's work already exists
 * - doneMessage: ( detail ) => string, shown on the next step after it
 * - autoNote: Says the step moves on by itself, and when
 * - altAction: { label, hereLabel, type: 'next' | 'switch-path', path, to }
 * - alertOn: [ { event, text } ], a screen event that puts a warning on the
 *   card until the step changes (a key the provider refused)
 * - reloadsAfterAdvance: The screen reloads or redirects right after the
 *   event, so the advance is marked pending and the next load reconciles it
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import { findTarget, isShown, readAttr, readNumber, readValue } from './dom';

/**
 * Step types
 */
export const STEP_TYPE = {
	MODAL: 'modal',
	SPOTLIGHT: 'spotlight',
};

/**
 * Question paths
 *
 * AI_KEY is the AI path for a site without a key yet: it starts by
 * connecting a provider (offered on the welcome).
 */
export const TOUR_PATH = {
	MANUAL: 'manual',
	AI: 'ai',
	AI_KEY: 'ai_key',
};

/**
 * Whether a path generates its questions with AI
 *
 * @param {string} path TOUR_PATH value.
 * @return {boolean} True for AI and AI_KEY.
 */
export const isAiPath = (path) => TOUR_PATH.AI === path || TOUR_PATH.AI_KEY === path;

/**
 * Build a screen predicate for a step's matches
 *
 * @param {string}        page    The admin page slug.
 * @param {string[]|null} actions Allowed action values ('' for none), or null for any.
 * @return {Function} ( URLSearchParams ) => boolean.
 */
export const onScreen = (page, actions = null) => (urlParams) =>
	urlParams.get('page') === page && (!actions || actions.includes(urlParams.get('action') || ''));

/**
 * Unique, positive IDs
 *
 * @param {Array} ids IDs.
 * @return {number[]} IDs.
 */
const uniqueIds = (ids) => [...new Set((ids || []).map((id) => parseInt(id, 10)).filter((id) => id > 0))];

const QUESTION_EDITOR = '.ppq-question-editor-container';
const QUIZ_EDITOR = '.ppq-quiz-editor-container';
const QUESTIONS_TAB = `${QUIZ_EDITOR} .ant-tabs-tab[data-node-key="questions"]`;
const SETTINGS_TAB = `${QUIZ_EDITOR} .ant-tabs-tab[data-node-key="settings"]`;
const TEMPLATE_MENU = '.ppq-apply-template-menu:not(.ant-dropdown-hidden) .ant-dropdown-menu';
const TEMPLATE_MODAL = '.ppq-apply-template-modal';
const PICKER = '.ppq-question-picker-modal';
// Each answer's Correct button (a radio, or a checkbox for multiple answer).
const CORRECT_CONTROLS = '.ppq-question-answers-card .ant-radio-wrapper, .ppq-question-answers-card .ant-checkbox-wrapper';

// The plugin's admin menu, and the screens a step can be reached from.
const MENU = '#toplevel_page_pressprimer-quiz';
const QUESTIONS = 'pressprimer-quiz-questions';
const BANKS = 'pressprimer-quiz-banks';
const QUIZZES = 'pressprimer-quiz-quizzes';
const REPORTS = 'pressprimer-quiz-reports';
const SETTINGS = 'pressprimer-quiz-settings';

/**
 * Whether the admin menu is folded to icons (folded by the admin, or by
 * WordPress between 783 and 960 px wide)
 *
 * Its submenus then show only while the admin points at a menu.
 *
 * @return {boolean} True when folded.
 */
const isMenuFolded = () => {
	const body = document.body.classList;
	return body.contains('folded') || (body.contains('auto-fold') && !!window.matchMedia && window.matchMedia('(min-width: 783px) and (max-width: 960px)').matches);
};

/**
 * Whether an element is on screen right now
 *
 * @param {string} selector Selector.
 * @return {boolean} True when part of it is in the viewport.
 */
const isOnScreen = (selector) => {
	const element = findTarget(selector);
	if (!element) {
		return false;
	}

	const rect = element.getBoundingClientRect();
	return rect.bottom > 0 && rect.right > 0 && rect.top < window.innerHeight && rect.left < window.innerWidth;
};

/**
 * Text as the screen shows it (the admin menu's names follow white-label
 * and translations)
 *
 * @param {string} selector Selector.
 * @param {string} fallback Text when the element is missing.
 * @return {string} Text.
 */
const screenText = (selector, fallback) => {
	const element = document.querySelector(selector);
	const text = element ? element.textContent.replace(/\s+/g, ' ').trim() : '';
	return text || fallback;
};

/**
 * The plugin's name in the admin menu
 *
 * @return {string} Name.
 */
const menuName = () => screenText(`${MENU} .wp-menu-name`, window.pressprimerQuizOnboardingData?.pluginName || __('PressPrimer Quiz', 'pressprimer-quiz'));

/**
 * An admin menu item's link
 *
 * @param {string} slug Screen slug.
 * @return {string} Selector.
 */
const menuItem = (slug) => `${MENU} .wp-submenu a[href="admin.php?page=${slug}"]`;

/**
 * The way's first row: the step's screen in the admin menu
 *
 * With the menu folded, the item shows only while the admin points at the
 * plugin's menu: the row says so and frames the menu until it opens. (A
 * long menu that has scrolled out of view is brought back by the frame.)
 *
 * @param {string} slug  Screen slug.
 * @param {string} label The item's name, when the menu doesn't show it.
 * @return {Object} Task (its done check is added with the route).
 */
const menuTask = (slug, label) => {
	const item = () => screenText(menuItem(slug), label);

	return {
		id: 'menu',
		label: () =>
			!isMenuFolded()
				? sprintf(
					/* translators: %s: an admin menu item, e.g. Questions. */
					__('Click %s in the admin menu', 'pressprimer-quiz'),
					item()
				)
				: sprintf(
					/* translators: 1: the plugin's admin menu name, 2: an item in it, e.g. Questions. */
					__('Point at %1$s in the admin menu, then click %2$s', 'pressprimer-quiz'),
					menuName(),
					item()
				),
		hint: () =>
			!isMenuFolded()
				? sprintf(
					/* translators: %s: the plugin's admin menu name. */
					__('It’s under %s, on the left.', 'pressprimer-quiz'),
					menuName()
				)
				: '',
		// Folded: the plugin's menu until its submenu opens.
		selector: () => (!isMenuFolded() || isOnScreen(menuItem(slug)) ? menuItem(slug) : `${MENU} > a.menu-top`),
		position: 'right',
	};
};

/**
 * The way's second row: a list screen's Add New
 *
 * @param {string} slug Screen slug.
 * @return {Object} Task.
 */
const addNewTask = (slug) => ({
	label: __('Click Add New', 'pressprimer-quiz'),
	hint: () =>
		sprintf(
			/* translators: %s: the screen's heading, e.g. Questions. */
			__('It’s next to the %s heading.', 'pressprimer-quiz'),
			screenText('.wrap h1.wp-heading-inline', __('page', 'pressprimer-quiz'))
		),
	selector: `.wrap a.page-title-action[href*="page=${slug}&action=new"]`,
	position: 'bottom',
});

/**
 * The way's second row: the admin's own item in a list, opened with Edit
 *
 * List rows show Edit while the pointer is over them.
 *
 * @param {string} label   Row label ("Open your quiz").
 * @param {string} editUrl The end of the item's Edit link.
 * @return {Object} Task.
 */
const openRowTask = (label, editUrl) => ({
	label,
	hint: __('Point at it in the list, then click Edit.', 'pressprimer-quiz'),
	selector: `.wp-list-table tbody tr:has(a[href$="${editUrl}"])`,
	position: 'bottom',
});

/**
 * A published quiz save
 *
 * @param {Object} detail ppq-quiz-saved detail.
 * @return {boolean} True when the quiz was saved as Published.
 */
const savedPublished = (detail) => 'published' === detail.status && !!detail.quizId;

/**
 * Whether the run has any questions
 *
 * @param {Object} run Run record.
 * @return {boolean} True when it has one.
 */
const hasQuestions = (run) => !!(run.question_ids && run.question_ids.length);

/**
 * Whether the run's questions in the picker are all ticked
 *
 * Only the rows on the list's current page count. With none of them shown
 * (the admin searched), any ticked row counts.
 *
 * @param {Object} run Run record.
 * @return {boolean} True when they are.
 */
const pickedRunQuestions = (run) => {
	const rows = (run.question_ids || [])
		.map((id) => document.querySelector(`${PICKER} tr[data-row-key="${parseInt(id, 10)}"]`))
		.filter(Boolean);

	return rows.length
		? rows.every((row) => row.classList.contains('ant-table-row-selected'))
		: isShown(`${PICKER} .ant-table-row-selected`);
};

// The AI settings on this page: a provider was picked, or a provider with a
// key is ready (a key saved, or a provider chosen that has one).
let providerPickedHere = false;
let aiReadyHere = false;
document.addEventListener('ppq-ai-provider-changed', (event) => {
	providerPickedHere = true;
	aiReadyHere = aiReadyHere || !!(event.detail && event.detail.configured);
});
document.addEventListener('ppq-ai-key-saved', () => {
	aiReadyHere = true;
});
// Clicking the provider that's already chosen changes nothing on screen, but
// the admin has made their choice.
document.addEventListener(
	'click',
	(event) => {
		if (event.target instanceof window.Element && event.target.closest('.ppq-ai-provider-switch')) {
			providerPickedHere = true;
		}
	},
	true
);

/**
 * Whether the site has an AI key for the active provider (at page load, or
 * saved since)
 *
 * @return {boolean} True when it does.
 */
const aiReady = () => aiReadyHere || !!window.pressprimerQuizOnboardingData?.ai?.enabled;

// The quiz this page's editor just saved. After a first save the editor
// stays on action=new while its save hooks finish, and only then swaps the
// address for action=edit&quiz=N: that editor already holds the run's quiz.
let quizSavedHere = 0;
document.addEventListener('ppq-quiz-saved', (event) => {
	quizSavedHere = parseInt(event.detail && event.detail.quizId, 10) || 0;
});

/**
 * Whether an editor's status is set to something other than Published
 *
 * @param {string} editor The editor's container selector.
 * @return {boolean} True for a draft (or archived) question or quiz.
 */
const isDraft = (editor) => {
	const status = readAttr(editor, 'data-status');
	return !!status && 'published' !== status;
};

/**
 * The way to the quiz editor: Quizzes, then Add New, or the run's quiz
 *
 * @param {Object} run Run record.
 * @return {Object} Route.
 */
const quizRoute = (run) => ({
	slug: QUIZZES,
	label: __('Quizzes', 'pressprimer-quiz'),
	entry: run.quiz_id
		? openRowTask(__('Open your quiz', 'pressprimer-quiz'), `action=edit&quiz=${parseInt(run.quiz_id, 10)}`)
		: addNewTask(QUIZZES),
});

/**
 * Tour steps, both paths, in tour order
 */
export const TOUR_STEPS = [
	// 1. Welcome
	{
		id: 'welcome',
		type: STEP_TYPE.MODAL,
		title: __("Let's build your first quiz", 'pressprimer-quiz'),
	},

	// 2. Connect an AI provider (AI_KEY: no key yet, and the admin chose AI)
	{
		id: 'connect-ai',
		type: STEP_TYPE.SPOTLIGHT,
		paths: [TOUR_PATH.AI_KEY],
		title: __('Connect an AI provider', 'pressprimer-quiz'),
		content: __('Generating questions needs an API key from OpenAI or Anthropic. You’ll paste it in Settings, then the tour generates questions with it.', 'pressprimer-quiz'),
		route: () => ({
			slug: SETTINGS,
			label: __('Settings', 'pressprimer-quiz'),
			entry: {
				label: __('Click Integrations', 'pressprimer-quiz'),
				hint: __('It’s in the list on the left.', 'pressprimer-quiz'),
				selector: '.ppq-settings-tab[data-tab="integrations"]',
				position: 'right',
			},
		}),
		selector: '.ppq-ai-provider-settings',
		position: 'right',
		tasks: [
			{
				id: 'provider',
				label: __('Choose your AI provider', 'pressprimer-quiz'),
				hint: __('Pick the company your key is from.', 'pressprimer-quiz'),
				selector: '.ppq-ai-provider-switch',
				position: 'right',
				// The switch always has a value: picking one, or moving on to
				// the key, counts.
				done: () => providerPickedHere || !!readValue('.ppq-api-key-input'),
			},
			{
				id: 'key',
				label: __('Paste your API key', 'pressprimer-quiz'),
				hint: __('No key yet? The link under the box opens your provider’s site, where you can create one.', 'pressprimer-quiz'),
				selector: '.ppq-api-key-input',
				position: 'bottom',
				holdWhileTyping: true,
				done: () => !!readValue('.ppq-api-key-input'),
			},
			{
				id: 'save',
				label: __('Click Save Key', 'pressprimer-quiz'),
				hint: __('Your key is checked with the provider before it’s saved.', 'pressprimer-quiz'),
				selector: '.ppq-api-key-save',
				position: 'bottom',
			},
		],
		// The Integrations tab of Settings (the tabs switch without a page load).
		matches: (urlParams) =>
			onScreen(SETTINGS)(urlParams)
			&& ('integrations' === urlParams.get('tab') || isShown('.ppq-settings-tab--active[data-tab="integrations"]')),
		advanceOn: [
			{ event: 'ppq-ai-key-saved' },
			// A provider that already has a key is ready too.
			{ event: 'ppq-ai-provider-changed', when: (detail) => !!detail.configured },
		],
		alertOn: [
			{
				event: 'ppq-ai-key-refused',
				text: __('Your provider didn’t accept that key. Check it and click Save Key again, or write a question yourself instead.', 'pressprimer-quiz'),
			},
		],
		complete: aiReady,
		doneMessage: (detail) =>
			detail.saved ? __('API key saved.', 'pressprimer-quiz') : __('AI provider connected.', 'pressprimer-quiz'),
		autoNote: __('The tour moves on by itself when your key is saved.', 'pressprimer-quiz'),
		altAction: {
			label: __('Write a question myself instead', 'pressprimer-quiz'),
			hereLabel: __('Write a question here instead', 'pressprimer-quiz'),
			type: 'switch-path',
			path: TOUR_PATH.MANUAL,
			to: 'write-question',
		},
	},

	// 2. Write one question (no AI key)
	{
		id: 'write-question',
		type: STEP_TYPE.SPOTLIGHT,
		paths: [TOUR_PATH.MANUAL],
		title: __('Write one question', 'pressprimer-quiz'),
		content: __('Type a question, add at least two answers, and mark the correct one. Then click Save Question.', 'pressprimer-quiz'),
		routeContent: () =>
			sprintf(
				/* translators: %s: the plugin's admin menu name. */
				__('Questions live under %s in the admin menu. Open the question editor, write one question, and save it.', 'pressprimer-quiz'),
				menuName()
			),
		// A question saved as a draft is kept (record runs without when) and
		// is opened again, to publish it.
		route: (run) => ({
			slug: QUESTIONS,
			label: __('Questions', 'pressprimer-quiz'),
			entry: hasQuestions(run)
				? openRowTask(__('Open your question', 'pressprimer-quiz'), `action=edit&question=${parseInt(run.question_ids[0], 10)}`)
				: addNewTask(QUESTIONS),
		}),
		selector: QUESTION_EDITOR,
		position: 'left',
		tasks: [
			{
				id: 'stem',
				label: __('Type your question', 'pressprimer-quiz'),
				hint: __('Click in the Question Text box and type a question.', 'pressprimer-quiz'),
				selector: '.ppq-question-stem-card',
				position: 'right',
				typeAt: '#ppq-stem-editor_ifr',
				holdWhileTyping: true,
				done: () => readAttr(QUESTION_EDITOR, 'data-stem-filled') === '1',
			},
			{
				id: 'answers',
				label: __('Add at least two answers', 'pressprimer-quiz'),
				hint: __('Type each answer in its own box.', 'pressprimer-quiz'),
				selector: '.ppq-question-answers-card',
				position: 'right',
				keepVisible: CORRECT_CONTROLS,
				holdWhileTyping: true,
				done: () => readNumber(QUESTION_EDITOR, 'data-answers-filled') >= 2,
			},
			{
				id: 'correct',
				label: __('Mark the correct one', 'pressprimer-quiz'),
				hint: __('Click Correct beside the right answer.', 'pressprimer-quiz'),
				selector: '.ppq-question-answers-card',
				position: 'right',
				keepVisible: CORRECT_CONTROLS,
				done: () => readNumber(QUESTION_EDITOR, 'data-correct-count') >= 1,
			},
			{
				id: 'publish',
				label: __('Change Status to Published', 'pressprimer-quiz'),
				hint: __('Draft questions can’t be added to quizzes.', 'pressprimer-quiz'),
				selector: '.ppq-question-status-field .ant-select',
				position: 'left',
				showIf: () => isDraft(QUESTION_EDITOR),
				done: () => readAttr(QUESTION_EDITOR, 'data-status') === 'published',
			},
			{
				id: 'save',
				label: __('Click Save Question', 'pressprimer-quiz'),
				selector: '.ppq-question-save-button',
				position: 'left',
			},
		],
		matches: onScreen(QUESTIONS, ['new', 'edit']),
		advanceOn: [
			{
				event: 'ppq-question-saved',
				when: (detail) => 'published' === detail.status,
				record: (detail, run) => ({ question_ids: uniqueIds([...(run.question_ids || []), detail.questionId]) }),
			},
		],
		// On another screen (Back), the saved question is enough.
		complete: (run) => hasQuestions(run) && !isDraft(QUESTION_EDITOR),
		doneMessage: () => __('Question saved.', 'pressprimer-quiz'),
		autoNote: __('The tour moves on by itself when you save the question.', 'pressprimer-quiz'),
		reloadsAfterAdvance: true,
	},

	// 2/3. Create a question bank (the AI paths)
	{
		id: 'create-bank',
		type: STEP_TYPE.SPOTLIGHT,
		paths: [TOUR_PATH.AI, TOUR_PATH.AI_KEY],
		title: __('Create a question bank', 'pressprimer-quiz'),
		content: __('A bank holds related questions so you can reuse them across quizzes. Name this one after your course or topic, then click Create Bank.', 'pressprimer-quiz'),
		routeContent: () =>
			sprintf(
				/* translators: %s: the plugin's admin menu name. */
				__('Question banks live under %s in the admin menu. Start a new bank, name it, and save it.', 'pressprimer-quiz'),
				menuName()
			),
		route: (run) => ({
			slug: BANKS,
			label: __('Question Banks', 'pressprimer-quiz'),
			entry: run.bank_id
				? openRowTask(__('Open your bank', 'pressprimer-quiz'), `action=edit&bank_id=${parseInt(run.bank_id, 10)}`)
				: addNewTask(BANKS),
		}),
		selector: '.ppq-bank-editor .ant-card',
		position: 'bottom',
		tasks: [
			{
				id: 'name',
				label: __('Name the bank', 'pressprimer-quiz'),
				hint: __('Your course or topic makes a good name.', 'pressprimer-quiz'),
				selector: '.ppq-bank-name-field .ant-input',
				position: 'bottom',
				holdWhileTyping: true,
				done: () => !!readValue('.ppq-bank-name-field input'),
			},
			{
				id: 'save',
				// Back from the next step opens the bank they made.
				label: (run) =>
					run.bank_id
						? __('Click Update Bank', 'pressprimer-quiz')
						: __('Click Create Bank', 'pressprimer-quiz'),
				selector: '.ppq-bank-save-button',
				position: 'bottom',
			},
		],
		matches: (urlParams, run) =>
			run.bank_id
				? onScreen(BANKS, ['edit'])(urlParams) && parseInt(urlParams.get('bank_id'), 10) === parseInt(run.bank_id, 10)
				: onScreen(BANKS, ['new'])(urlParams),
		advanceOn: [
			{
				event: 'ppq-bank-saved',
				when: (detail, run) => !!detail.isNew || parseInt(detail.bankId, 10) === parseInt(run.bank_id, 10),
				record: (detail) => ({ bank_id: detail.bankId }),
			},
		],
		complete: (run) => !!run.bank_id,
		doneMessage: () => __('Bank created.', 'pressprimer-quiz'),
		autoNote: __('The tour moves on by itself when you create the bank.', 'pressprimer-quiz'),
		reloadsAfterAdvance: true,
	},

	// 3/4. Generate questions (the AI paths)
	{
		id: 'generate',
		type: STEP_TYPE.SPOTLIGHT,
		paths: [TOUR_PATH.AI, TOUR_PATH.AI_KEY],
		title: __('Generate questions with AI', 'pressprimer-quiz'),
		content: __('Paste a paragraph or two from your course and click Generate Questions. Look them over, keep the ones you like, and click Add Selected Questions to Bank.', 'pressprimer-quiz'),
		routeContent: __('Questions are generated inside your bank. Open it from Question Banks in the admin menu.', 'pressprimer-quiz'),
		route: (run) => ({
			slug: BANKS,
			label: __('Question Banks', 'pressprimer-quiz'),
			entry: {
				label: __('Click your bank', 'pressprimer-quiz'),
				hint: __('It’s the one you created.', 'pressprimer-quiz'),
				selector: `.wp-list-table a[href$="action=view&bank_id=${parseInt(run.bank_id, 10)}"]`,
				position: 'bottom',
			},
		}),
		selector: '#ppq-ai-generation-root',
		fallbackSelector: '.ppq-bank-add-tabs',
		position: 'right',
		tasks: [
			{
				id: 'source',
				label: __('Paste some course text', 'pressprimer-quiz'),
				hint: __('Copy a paragraph or two from a lesson and paste it into the Source Content box.', 'pressprimer-quiz'),
				// The text box, or the upload area when they choose a file.
				selector: '#ppq-ai-content, #ppq-ai-generation-root .ppq-ai-source',
				position: 'top',
				holdWhileTyping: true,
				done: () => readValue('#ppq-ai-content').length >= 50 || isShown('#ppq-ai-generation-root .ppq-ai-file') || isShown('.ppq-ai-question'),
			},
			{
				id: 'generate',
				label: __('Click Generate Questions', 'pressprimer-quiz'),
				hint: __('Writing them can take up to a minute.', 'pressprimer-quiz'),
				selector: '.ppq-ai-generate-button',
				position: 'right',
				done: () => isShown('.ppq-ai-question'),
			},
			{
				id: 'select',
				label: __('Select the questions to keep', 'pressprimer-quiz'),
				hint: __('Tick each one you like, or click Select All.', 'pressprimer-quiz'),
				selector: '.ppq-ai-results .ant-card-extra',
				// They read the questions now: a small card in a corner,
				// nothing dimmed.
				review: true,
				done: () => isShown('.ppq-ai-question--selected'),
			},
			{
				id: 'save',
				label: __('Click Add Selected Questions to Bank', 'pressprimer-quiz'),
				selector: '.ppq-ai-save .ant-btn',
				position: 'bottom',
			},
		],
		matches: (urlParams, run) =>
			onScreen(BANKS, ['view'])(urlParams) && parseInt(urlParams.get('bank_id'), 10) === parseInt(run.bank_id, 10),
		requires: ['bank_id'],
		requiresStep: 'create-bank',
		advanceOn: [
			{
				event: 'ppq-bank-questions-added',
				record: (detail, run) => ({ question_ids: uniqueIds([...(run.question_ids || []), ...(detail.questionIds || [])]) }),
			},
		],
		complete: hasQuestions,
		doneMessage: (detail) => {
			const count = (detail.questionIds || []).length;
			return sprintf(
				/* translators: %d: number of questions added to the bank. */
				_n('%d question added to your bank.', '%d questions added to your bank.', count, 'pressprimer-quiz'),
				count
			);
		},
		autoNote: __('The tour moves on by itself when you add questions to the bank.', 'pressprimer-quiz'),
		altAction: {
			label: __('Write a question myself instead', 'pressprimer-quiz'),
			// On the question editor, where the new path starts.
			hereLabel: __('Write a question here instead', 'pressprimer-quiz'),
			type: 'switch-path',
			path: TOUR_PATH.MANUAL,
			to: 'write-question',
		},
	},

	// 3/4/5. Start from a template (manual / AI / AI_KEY)
	{
		id: 'template',
		type: STEP_TYPE.SPOTLIGHT,
		title: __('Start from a template', 'pressprimer-quiz'),
		content: () =>
			isShown('.ppq-settings-defaults-tag')
				? __("Your site's default template is already filled in. Keep it, or apply another.", 'pressprimer-quiz')
				: __('Templates set a quiz’s rules in one step. Standard Graded suits most first quizzes: graded, a few attempts allowed, answers shown after finishing. Click Apply template and choose it.', 'pressprimer-quiz'),
		routeContent: __('Now build the quiz. Quizzes are in the admin menu too.', 'pressprimer-quiz'),
		route: quizRoute,
		selector: '.ppq-settings-toolbar',
		fallbackSelector: SETTINGS_TAB,
		position: 'bottom',
		modal: TEMPLATE_MODAL,
		tasks: [
			{
				id: 'open',
				label: __('Click Apply template', 'pressprimer-quiz'),
				hint: __('A list of templates opens.', 'pressprimer-quiz'),
				selector: '.ppq-apply-template-button',
				position: 'bottom',
				done: () => isShown(TEMPLATE_MENU),
			},
			{
				id: 'choose',
				label: () =>
					isShown('.ppq-settings-defaults-tag')
						? __('Choose a template', 'pressprimer-quiz')
						: __('Choose Standard Graded', 'pressprimer-quiz'),
				hint: () =>
					isShown('.ppq-settings-defaults-tag')
						? ''
						: __('It’s under Presets.', 'pressprimer-quiz'),
				selector: TEMPLATE_MENU,
				position: 'right',
			},
			{
				id: 'confirm',
				label: __('Click Apply to editor', 'pressprimer-quiz'),
				hint: __('This fills in the settings. Nothing is saved until you save the quiz.', 'pressprimer-quiz'),
				selector: `${TEMPLATE_MODAL} .ant-modal-footer .ant-btn-primary`,
				position: 'top',
				inModal: true,
			},
		],
		matches: onScreen(QUIZZES, ['new', 'edit']),
		advanceOn: [
			{ event: 'ppq-quiz-template-applied' },
			// Saved without a template: the quiz is named and saved already.
			{
				event: 'ppq-quiz-saved',
				when: savedPublished,
				record: (detail) => ({ quiz_id: detail.quizId }),
				to: 'add-questions',
			},
		],
		complete: (run) => !!run.quiz_id,
		doneMessage: () => __('Template applied.', 'pressprimer-quiz'),
		autoNote: __('The tour moves on by itself when you apply a template.', 'pressprimer-quiz'),
		altAction: {
			label: __('Keep the defaults', 'pressprimer-quiz'),
			type: 'next',
		},
	},

	// 4/5/6. Name it and save
	{
		id: 'name-save',
		type: STEP_TYPE.SPOTLIGHT,
		title: __('Name it and save', 'pressprimer-quiz'),
		content: __('Give the quiz a title your students will see, then click Save Quiz.', 'pressprimer-quiz'),
		routeContent: __('This step is in the quiz editor. Open it from Quizzes in the admin menu.', 'pressprimer-quiz'),
		route: quizRoute,
		selector: '#ppq-settings-basic-info',
		fallbackSelector: SETTINGS_TAB,
		position: 'right',
		tasks: [
			{
				id: 'title',
				label: __('Give it a title', 'pressprimer-quiz'),
				hint: __('Students see it when they take the quiz.', 'pressprimer-quiz'),
				selector: '.ppq-quiz-title-field .ant-input',
				position: 'right',
				holdWhileTyping: true,
				done: () => readAttr(QUIZ_EDITOR, 'data-title-filled') === '1',
			},
			{
				id: 'publish',
				label: __('Change Status to Published', 'pressprimer-quiz'),
				hint: __('Students can only take a published quiz.', 'pressprimer-quiz'),
				selector: '.ppq-quiz-status-field .ant-select',
				position: 'right',
				showIf: () => isDraft(QUIZ_EDITOR),
				done: () => readAttr(QUIZ_EDITOR, 'data-status') === 'published',
			},
			{
				id: 'save',
				label: __('Click Save Quiz', 'pressprimer-quiz'),
				selector: '.ppq-quiz-save-button',
				position: 'bottom',
			},
		],
		matches: onScreen(QUIZZES, ['new', 'edit']),
		advanceOn: [
			{
				event: 'ppq-quiz-saved',
				when: savedPublished,
				record: (detail) => ({ quiz_id: detail.quizId }),
			},
		],
		complete: (run) => !!run.quiz_id && !isDraft(QUIZ_EDITOR),
		doneMessage: () => __('Quiz saved.', 'pressprimer-quiz'),
		autoNote: __('The tour moves on by itself when you save the quiz.', 'pressprimer-quiz'),
	},

	// 5/6/7. Add your questions
	{
		id: 'add-questions',
		type: STEP_TYPE.SPOTLIGHT,
		title: __('Add your questions', 'pressprimer-quiz'),
		content: (run) =>
			isAiPath(run.path)
				? __('Click Add Questions, select the questions you generated, and add them.', 'pressprimer-quiz')
				: __('Click Add Questions, select the question you wrote, and add it.', 'pressprimer-quiz'),
		routeContent: __('This step is in your quiz. Open it from Quizzes in the admin menu.', 'pressprimer-quiz'),
		route: quizRoute,
		selector: '.ppq-add-questions-button',
		fallbackSelector: QUESTIONS_TAB,
		position: 'bottom',
		modal: PICKER,
		tasks: [
			{
				id: 'tab',
				label: __('Open the Questions tab', 'pressprimer-quiz'),
				selector: QUESTIONS_TAB,
				position: 'bottom',
				done: () => isShown(`${QUESTIONS_TAB}.ant-tabs-tab-active`),
			},
			{
				id: 'add',
				label: __('Click Add Questions', 'pressprimer-quiz'),
				hint: __('A list of your questions opens.', 'pressprimer-quiz'),
				selector: '.ppq-add-questions-button',
				position: 'bottom',
			},
			{
				id: 'pick',
				label: (run) =>
					isAiPath(run.path)
						? __('Tick the questions you generated', 'pressprimer-quiz')
						: __('Tick the question you wrote', 'pressprimer-quiz'),
				hint: __('The newest questions are at the top.', 'pressprimer-quiz'),
				// The run's questions shown on this page of the list, framed
				// together.
				selector: `${PICKER} .ant-table-tbody`,
				targetFor: (run) =>
					hasQuestions(run)
						? run.question_ids.map((id) => `${PICKER} tr[data-row-key="${parseInt(id, 10)}"]`).join(', ')
						: '',
				group: true,
				position: 'left',
				inModal: true,
				// All of them, so the list doesn't scroll away to Add
				// Selected while they're still ticking.
				done: pickedRunQuestions,
			},
			{
				id: 'confirm',
				label: __('Click Add Selected', 'pressprimer-quiz'),
				selector: `${PICKER} .ant-modal-footer .ant-btn-primary`,
				position: 'top',
				inModal: true,
			},
		],
		matches: (urlParams, run) => {
			const quizId = parseInt(run.quiz_id, 10);
			return onScreen(QUIZZES, ['edit'])(urlParams)
				? parseInt(urlParams.get('quiz'), 10) === quizId
				: onScreen(QUIZZES, ['new'])(urlParams) && !!quizId && quizSavedHere === quizId;
		},
		requires: ['quiz_id'],
		requiresStep: 'template',
		advanceOn: [
			{
				event: 'ppq-quiz-items-changed',
				when: (detail) => 'added' === detail.action && detail.count > 0,
			},
		],
		// On another screen (Back), the page made from it is enough: the
		// page step needs a quiz with questions.
		complete: (run) =>
			isShown(QUIZ_EDITOR) ? readNumber('.ppq-quiz-questions-panel', 'data-item-count') > 0 : !!run.page_id,
		doneMessage: (detail) =>
			sprintf(
				/* translators: %d: number of questions in the quiz. */
				_n('Your quiz has %d question.', 'Your quiz has %d questions.', detail.count || 1, 'pressprimer-quiz'),
				detail.count || 1
			),
		autoNote: __('The tour moves on by itself when you add a question.', 'pressprimer-quiz'),
	},

	// 6/7/8. Put it on a page (and take it)
	{
		id: 'page',
		type: STEP_TYPE.MODAL,
		title: __('Put it on a page', 'pressprimer-quiz'),
		requires: ['quiz_id'],
		requiresStep: 'template',
	},

	// 7/8/9. Your attempt is in Reports
	{
		id: 'results',
		type: STEP_TYPE.SPOTLIGHT,
		title: __("Here's your attempt", 'pressprimer-quiz'),
		content: (run) =>
			run.attempt_id
				? __('Every attempt lands here. Click yours to see the score, each answer, and the time taken.', 'pressprimer-quiz')
				: __('Every attempt lands here. When you take your quiz, yours will be at the top: click it to see the score, each answer, and the time taken.', 'pressprimer-quiz'),
		routeContent: (run) =>
			run.attempt_id
				? __('Every attempt lands in Reports. Open yours to see the score, each answer, and the time taken.', 'pressprimer-quiz')
				: __('Every attempt lands in Reports. When you take your quiz, yours will be at the top.', 'pressprimer-quiz'),
		route: () => ({
			slug: REPORTS,
			label: __('Reports', 'pressprimer-quiz'),
			entry: {
				label: __('Click Recent Attempts', 'pressprimer-quiz'),
				hint: __('It lists every attempt, newest first.', 'pressprimer-quiz'),
				selector: '.ppq-report-card[data-report-key="recent-attempts"]',
				position: 'bottom',
			},
		}),
		selector: '.ppq-reports-table',
		fallbackSelector: '.ppq-reports-table-card',
		position: 'bottom',
		tasks: [
			{
				id: 'open',
				label: (run) =>
					run.attempt_id
						? __('Open your attempt', 'pressprimer-quiz')
						: __('Open an attempt', 'pressprimer-quiz'),
				hint: (run) =>
					run.attempt_id
						? __('Click its row to see the details.', 'pressprimer-quiz')
						: __('Click a row to see the details. Yours will be at the top once you take your quiz.', 'pressprimer-quiz'),
				// Their attempt's row; without one, the newest row. Never
				// someone else's row as theirs: when theirs isn't listed, the
				// table is framed.
				selector: (run) => (run.attempt_id ? '' : '.ppq-reports-table .ant-table-tbody tr.ant-table-row'),
				targetFor: (run) => (run.attempt_id ? `.ppq-reports-table tr[data-row-key="${parseInt(run.attempt_id, 10)}"]` : ''),
				done: () => isShown('.ppq-attempt-detail-modal, .ant-modal-wrap .ant-modal'),
				sticky: true,
			},
		],
		matches: (urlParams) => onScreen(REPORTS)(urlParams) && 'recent-attempts' === urlParams.get('report'),
	},

	// 8/9/10. You're all set
	{
		id: 'complete',
		type: STEP_TYPE.MODAL,
		title: __("You're all set!", 'pressprimer-quiz'),
	},
];

/**
 * The run's question path
 *
 * @param {Object} run Run record.
 * @return {string} TOUR_PATH value.
 */
export const getPath = (run) => (run && isAiPath(run.path) ? run.path : TOUR_PATH.MANUAL);

/**
 * The steps of one path, in order
 *
 * @param {string} path TOUR_PATH value.
 * @return {Object[]} Steps.
 */
export const getSequence = (path) => TOUR_STEPS.filter((step) => !step.paths || step.paths.includes(path));

/**
 * Get a step by id
 *
 * @param {string} stepId Step id.
 * @return {Object|null} Step or null.
 */
export const getStepById = (stepId) => TOUR_STEPS.find((step) => step.id === stepId) || null;

/**
 * A step's 1-based number on a path
 *
 * @param {string} stepId Step id.
 * @param {string} path   TOUR_PATH value.
 * @return {number} Step number, or 0 when the step isn't on the path.
 */
export const getStepNumber = (stepId, path) => getSequence(path).findIndex((step) => step.id === stepId) + 1;

/**
 * Number of steps on a path
 *
 * @param {string} path TOUR_PATH value.
 * @return {number} Step count.
 */
export const getTotalSteps = (path) => getSequence(path).length;

/**
 * The step before or after another on a path
 *
 * @param {string} stepId Step id.
 * @param {string} path   TOUR_PATH value.
 * @param {number} offset 1 for the next step, -1 for the previous one.
 * @return {string|null} Step id, or null past either end.
 */
export const getAdjacentStepId = (stepId, path, offset) => {
	const sequence = getSequence(path);
	const target = sequence[sequence.findIndex((step) => step.id === stepId) + offset];

	return target ? target.id : null;
};

/**
 * The step to return to when a step's records have gone
 *
 * Walks back until every required run field is present.
 *
 * @param {string} stepId Step id.
 * @param {Object} run    Run record.
 * @return {string} Step id (the same one when nothing is missing).
 */
export const getUsableStepId = (stepId, run) => {
	let current = getStepById(stepId);
	const seen = new Set();

	while (current && current.requires && !seen.has(current.id)) {
		seen.add(current.id);

		const missing = current.requires.some((field) => !run || !run[field] || (Array.isArray(run[field]) && !run[field].length));
		if (!missing) {
			break;
		}

		current = getStepById(current.requiresStep);
	}

	return current ? current.id : 'welcome';
};

/**
 * The way to a step's screen, as the first rows of its checklist
 *
 * The admin menu item, then what to click there. The menu row is done once
 * the admin is where the second row's link is (or already on the step's
 * screen); the second row once they're on the step's screen.
 *
 * @param {Object} step Step.
 * @param {Object} run  Run record.
 * @return {Object[]} Tasks ([] for a step without a route).
 */
export const getRouteTasks = (step, run = {}) => {
	if (!step || typeof step.route !== 'function') {
		return [];
	}

	const route = step.route(run || {});
	const onStepScreen = () => isOnCorrectPage(step, run);

	return [
		{
			...menuTask(route.slug, route.label),
			route: true,
			done: () => onStepScreen() || isShown(resolveText(route.entry.selector, run)),
		},
		{
			...route.entry,
			id: 'entry',
			route: true,
			done: onStepScreen,
		},
	];
};

/**
 * Check whether the current page hosts a step
 *
 * Modal steps render on any tour screen; spotlight steps only on theirs.
 *
 * @param {Object} step Step.
 * @param {Object} run  Run record.
 * @return {boolean} True when the step can render here.
 */
export const isOnCorrectPage = (step, run = {}) => {
	if (!step || step.type !== STEP_TYPE.SPOTLIGHT || typeof step.matches !== 'function') {
		return true;
	}

	return step.matches(new URLSearchParams(window.location.search), run || {});
};

/**
 * A step's copy for the run
 *
 * @param {Object}  step     Step.
 * @param {Object}  run      Run record.
 * @param {boolean} onScreen Whether the admin is on the step's screen.
 * @return {string} Content.
 */
export const getStepContent = (step, run = {}, onScreen = true) => {
	if (!step) return '';

	const content = !onScreen && step.routeContent ? step.routeContent : step.content;
	if (!content) return '';

	return typeof content === 'function' ? content(run || {}) : content;
};

/**
 * A task's label or hint for the run
 *
 * @param {string|Function} value String, or ( run ) => string.
 * @param {Object}          run   Run record.
 * @return {string} Text ('' for none).
 */
export const resolveText = (value, run = {}) => (typeof value === 'function' ? value(run || {}) : value || '');

/**
 * A task's own target selector for the run
 *
 * @param {Object} task Task.
 * @param {Object} run  Run record.
 * @return {string} Selector ('' for none).
 */
export const getTaskSelector = (task, run = {}) => resolveText(task && task.selector, run);
