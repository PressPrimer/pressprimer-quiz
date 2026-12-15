/**
 * Page Modal Component
 *
 * The "Put it on a page" step: one click puts the quiz on a published page
 * (POST /ppq/v1/onboarding/quiz-page, repeat-safe), and the step says how
 * to do it by hand next time. "Take it now" opens the page in a new tab,
 * whose results page tells the admin to close it; back in this tab, the
 * step checks for their attempt and lights up Next.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Alert, Button, Input, Spin } from 'antd';
import {
	CheckCircleFilled,
	CloseOutlined,
	CopyOutlined,
	ExportOutlined,
	FileAddOutlined,
	LeftOutlined,
	ReadOutlined,
	RightOutlined,
} from '@ant-design/icons';
import TourModal from './TourModal';
import ProgressBar from './ProgressBar';
import ResumedNote from './ResumedNote';

/**
 * Copy text to the clipboard
 *
 * @param {string} text Text.
 * @return {Promise<boolean>} Whether it was copied.
 */
const copyText = async (text) => {
	try {
		await window.navigator.clipboard.writeText(text);
		return true;
	} catch (e) {
		return false;
	}
};

/**
 * A read-only field with a Copy button
 *
 * @param {Object} props       Component props.
 * @param {string} props.value Text to copy.
 * @param {string} props.label Accessible label.
 */
const CopyField = ({ value, label }) => {
	const [copied, setCopied] = useState(false);

	return (
		<div className="ppq-onboarding-copy">
			<Input readOnly value={value} aria-label={label} onFocus={(e) => e.target.select()} />
			<Button
				icon={copied ? <CheckCircleFilled /> : <CopyOutlined />}
				onClick={async () => {
					if (await copyText(value)) {
						setCopied(true);
						setTimeout(() => setCopied(false), 2000);
					}
				}}
			>
				{copied ? __('Copied!', 'pressprimer-quiz') : __('Copy', 'pressprimer-quiz')}
			</Button>
		</div>
	);
};

/**
 * PageModal Component
 *
 * @param {Object}   props             Component props.
 * @param {string}   props.title       Step title.
 * @param {Object}   props.run         Run record (quiz_id, page_id, attempt_id).
 * @param {string}   props.justDone    Message for the step just completed.
 * @param {number}   props.currentStep Current step number.
 * @param {number}   props.totalSteps  Total step count.
 * @param {Function} props.onRecord    Keep run fields (attempt_id).
 * @param {Function} props.onPrev      Back to the previous step (null: no Back).
 * @param {Function} props.onNext      Go on to the results.
 * @param {Function} props.onClose     Close the tour.
 * @param {Object}   props.resumed     { onStartOver }: relaunched where the admin left off.
 */
const PageModal = ({ title, run, justDone = '', currentStep, totalSteps, onRecord, onPrev, onNext, onClose, resumed = null }) => {
	const data = window.pressprimerQuizOnboardingData || {};
	const canPublish = !!data.canPublishPages;
	// The page gets the PPQ Quiz block, or the shortcode on classic-editor sites.
	const blockEditor = false !== data.blockEditor;
	const lms = Array.isArray(data.lms) ? data.lms : [];
	const quizId = parseInt(run.quiz_id, 10) || 0;

	const [page, setPage] = useState(null);
	const [creating, setCreating] = useState(false);
	const [error, setError] = useState('');
	const [attempt, setAttempt] = useState(null);
	const [checking, setChecking] = useState(false);
	const recorded = useRef(!!run.attempt_id);
	const primaryRef = useRef(null);

	/**
	 * Create the page, or fetch the one the tour made before
	 */
	const createPage = useCallback(async () => {
		setCreating(true);
		setError('');

		try {
			const response = await apiFetch({
				path: '/ppq/v1/onboarding/quiz-page',
				method: 'POST',
				data: { quiz_id: quizId },
			});
			setPage(response);

			// Kept in the run, so coming back to this step shows the page.
			if (response && response.page_id && parseInt(response.page_id, 10) !== parseInt(run.page_id, 10)) {
				onRecord({ page_id: parseInt(response.page_id, 10) });
			}
		} catch (requestError) {
			setError(requestError?.message || __('The page could not be created. Please try again.', 'pressprimer-quiz'));
		} finally {
			setCreating(false);
		}
	}, [quizId, run.page_id, onRecord]);

	/**
	 * Look for the admin's attempt on the quiz
	 */
	const checkAttempt = useCallback(async () => {
		if (!quizId) {
			return;
		}

		setChecking(true);

		try {
			const response = await apiFetch({
				path: `/ppq/v1/statistics/attempts?quiz_id=${quizId}&per_page=1`,
			});
			const latest = response?.data?.items?.[0];

			if (latest) {
				setAttempt(latest);

				if (!recorded.current) {
					recorded.current = true;
					onRecord({ attempt_id: parseInt(latest.id, 10) });
				}
			}
		} catch (e) {
			// Checked again when the window regains focus.
		} finally {
			setChecking(false);
		}
	}, [quizId, onRecord]);

	/**
	 * On open: the page made earlier (repeat-safe), and any attempt so far
	 */
	useEffect(() => {
		if (canPublish && run.page_id) {
			createPage();
		}
		checkAttempt();
		// Open only.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, []);

	/**
	 * Check again whenever the admin comes back to this tab
	 */
	useEffect(() => {
		const onFocus = () => checkAttempt();
		const onVisible = () => {
			if ('visible' === document.visibilityState) {
				checkAttempt();
			}
		};

		window.addEventListener('focus', onFocus);
		document.addEventListener('visibilitychange', onVisible);

		return () => {
			window.removeEventListener('focus', onFocus);
			document.removeEventListener('visibilitychange', onVisible);
		};
	}, [checkAttempt]);

	const lmsPointer = lms.length > 0 && (
		<p className="ppq-onboarding-page__lms">
			<ReadOutlined aria-hidden="true" />
			<span>
				{__('You can also add quizzes to your course lessons.', 'pressprimer-quiz')}
				{lms[0].url && (
					<>
						{' '}
						<a href={lms[0].url} target="_blank" rel="noopener noreferrer">
							{__('How to add a quiz to a lesson', 'pressprimer-quiz')}
						</a>
					</>
				)}
			</span>
		</p>
	);

	const shortcode = `[pressprimer_quiz id="${quizId}"]`;

	let heading = title;
	let body = blockEditor
		? __('One click makes a published page with your quiz on it, using the PPQ Quiz block. You can edit the page later like any other.', 'pressprimer-quiz')
		: __('One click makes a published page with your quiz on it, using its shortcode. You can edit the page later like any other.', 'pressprimer-quiz');

	if (!canPublish) {
		body = '';
	} else if (page) {
		heading = __('Your quiz is live', 'pressprimer-quiz');
		body = __('Take it once yourself, so you have a result to look at in the next step.', 'pressprimer-quiz');
	}

	const score = attempt && null !== attempt.score_percent && undefined !== attempt.score_percent
		? Math.round(parseFloat(attempt.score_percent))
		: null;

	return (
		<TourModal
			className="ppq-onboarding-modal--page"
			labelledBy="ppq-page-title"
			onEscape={onClose}
			initialFocusRef={primaryRef}
		>
			<button
				type="button"
				className="ppq-onboarding-modal__close"
				onClick={onClose}
				aria-label={__('Close the tour', 'pressprimer-quiz')}
			>
				<CloseOutlined />
			</button>

			<div className="ppq-onboarding-modal__step">
				<span className="ppq-tooltip__eyebrow">
					{sprintf(
						/* translators: 1: current step number, 2: total number of steps */
						__('Step %1$d of %2$d', 'pressprimer-quiz'),
						currentStep,
						totalSteps
					)}
				</span>
				<ProgressBar currentStep={currentStep} totalSteps={totalSteps} />
			</div>

			{resumed && <ResumedNote onStartOver={resumed.onStartOver} />}

			{justDone && !page && (
				<div className="ppq-tooltip__done ppq-tooltip__done--centered" role="status">
					<CheckCircleFilled />
					<span>{justDone}</span>
				</div>
			)}

			<div className={`ppq-onboarding-page__badge${page ? ' ppq-onboarding-page__badge--live' : ''}`} aria-hidden="true">
				{page ? <CheckCircleFilled /> : <FileAddOutlined />}
			</div>

			<h2 id="ppq-page-title" className="ppq-onboarding-modal__title">{heading}</h2>
			{body && <p className="ppq-onboarding-modal__content">{body}</p>}

			{error && <Alert className="ppq-onboarding-page__error" type="error" showIcon message={error} />}

			{!canPublish && (
				<div className="ppq-onboarding-page__embed">
					<p>{__('Paste this shortcode into any page or post:', 'pressprimer-quiz')}</p>
					<CopyField value={shortcode} label={__('Quiz shortcode', 'pressprimer-quiz')} />
					<p>{__('In the block editor, add the PPQ Quiz block and choose this quiz.', 'pressprimer-quiz')}</p>
				</div>
			)}

			{canPublish && !page && (
				<div className="ppq-onboarding-modal__actions">
					<Button
						ref={primaryRef}
						type="primary"
						size="large"
						icon={<FileAddOutlined />}
						loading={creating}
						disabled={!quizId}
						onClick={createPage}
						className="ppq-onboarding-modal__start-btn"
					>
						{creating ? __('Creating the page…', 'pressprimer-quiz') : __('Create the page', 'pressprimer-quiz')}
					</Button>
				</div>
			)}

			{canPublish && page && (
				<>
					<div className="ppq-onboarding-page__url">
						<CopyField value={page.page_url} label={__('Quiz page address', 'pressprimer-quiz')} />
					</div>
					<p className="ppq-onboarding-page__how">
						{blockEditor
							? __('To put a quiz on any page later, add the PPQ Quiz block in the page editor.', 'pressprimer-quiz')
							: sprintf(
								/* translators: %s: the quiz's shortcode, e.g. [pressprimer_quiz id="3"]. */
								__('To put a quiz on any page later, paste its shortcode into the page: %s', 'pressprimer-quiz'),
								shortcode
							)}
					</p>
					{!attempt && (
						<div className="ppq-onboarding-modal__actions ppq-onboarding-modal__actions--stacked">
							<Button
								ref={primaryRef}
								type="primary"
								size="large"
								icon={<ExportOutlined />}
								href={page.page_url}
								target="_blank"
								rel="noopener noreferrer"
								className="ppq-onboarding-modal__start-btn"
							>
								{__('Take it now', 'pressprimer-quiz')}
							</Button>
							<p className="ppq-onboarding-page__newtab">
								{__('Opens in a new tab. Close it when you’re done to come back here.', 'pressprimer-quiz')}
							</p>
						</div>
					)}
				</>
			)}

			{(page || !canPublish) && (
				<div className={`ppq-onboarding-attempt${attempt ? ' ppq-onboarding-attempt--found' : ''}`} role="status">
					{attempt ? (
						<>
							<CheckCircleFilled />
							<span>
								{null !== score
									? sprintf(
										/* translators: %s: the attempt's score, e.g. 80%. */
										__('Your attempt is in: %s', 'pressprimer-quiz'),
										`${score}%`
									)
									: __('Your attempt is in.', 'pressprimer-quiz')}
							</span>
						</>
					) : (
						<>
							<Spin size="small" spinning={checking} />
							<span>{__("Waiting for your attempt. We'll spot it when you come back to this tab.", 'pressprimer-quiz')}</span>
						</>
					)}
				</div>
			)}

			{lmsPointer}

			<div className="ppq-onboarding-modal__nav">
				<div className="ppq-onboarding-modal__nav-left">
					{onPrev && (
						<Button type="text" icon={<LeftOutlined />} onClick={onPrev} className="ppq-onboarding-modal__back-btn">
							{__('Back', 'pressprimer-quiz')}
						</Button>
					)}
				</div>
				<div className="ppq-onboarding-modal__nav-right">
					{attempt ? (
						<Button
							type="primary"
							onClick={onNext}
							ref={primaryRef}
							className="ppq-onboarding-modal__next-btn"
						>
							{__('Next', 'pressprimer-quiz')}
							<RightOutlined />
						</Button>
					) : (
						<Button onClick={onNext} className="ppq-onboarding-modal__later-btn">
							{__("I'll take it later", 'pressprimer-quiz')}
							<RightOutlined />
						</Button>
					)}
				</div>
			</div>
		</TourModal>
	);
};

export default PageModal;
