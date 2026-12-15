/**
 * Welcome Modal Component
 *
 * The tour's first stop: what the admin is about to build, as a roadmap of
 * the milestones, with the question path the tour picked (generating with
 * the site's AI provider, or writing one question). The X, "Maybe later"
 * and Escape close it for now.
 *
 * On a phone-sized screen it says the tour waits for a computer instead;
 * "Got it" and the X hide it for this visit, and nothing is skipped.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Checkbox } from 'antd';
import {
	BarChartOutlined,
	CloseOutlined,
	EditOutlined,
	GlobalOutlined,
	PlayCircleOutlined,
	ProfileOutlined,
	RightOutlined,
	RobotOutlined,
} from '@ant-design/icons';
import TourModal from './TourModal';
import { TOUR_PATH } from '../tourSteps';

/**
 * WelcomeModal Component
 *
 * @param {Object}   props          Component props
 * @param {string}   props.title    Modal title
 * @param {string}   props.path     The question path (TOUR_PATH)
 * @param {string}   props.provider The AI provider's name ('' when unknown)
 * @param {Function} props.onStart  Start tour callback
 * @param {Function} props.onSetUpAi Start by connecting an AI provider (null: not offered)
 * @param {Function} props.onSkip   Close callback (receives the "Don't show this again" flag)
 * @param {boolean}  props.phone    A phone-sized screen: the tour waits for a computer
 * @param {Function} props.onHide   Hide it for this visit (phone)
 */
const WelcomeModal = ({ title, path, provider = '', onStart, onSetUpAi = null, onSkip, phone = false, onHide }) => {
	const data = window.pressprimerQuizOnboardingData || {};
	// Filtered: none under white-label unless a custom one is set (A21).
	const logoUrl = data.logoUrl || '';
	const pluginName = data.pluginName || 'PressPrimer Quiz';
	const mascotUrl = data.mascots?.welcome || '';
	const [dontShowAgain, setDontShowAgain] = useState(false);
	const startButtonRef = useRef(null);
	const close = phone ? onHide : () => onSkip(dontShowAgain);

	const isAi = TOUR_PATH.AI === path;

	let content = __("In a few minutes you'll write a question, build a quiz around it, put it on a page, and take it yourself, all in your real admin screens. Everything can be changed later.", 'pressprimer-quiz');
	if (isAi) {
		content = provider
			? sprintf(
				/* translators: %s: AI provider name, e.g. Anthropic. */
				__("In a few minutes you'll generate questions with %s, build a quiz around them, put it on a page, and take it yourself, all in your real admin screens. Everything can be changed later.", 'pressprimer-quiz'),
				provider
			)
			: __("In a few minutes you'll generate questions with AI, build a quiz around them, put it on a page, and take it yourself, all in your real admin screens. Everything can be changed later.", 'pressprimer-quiz');
	}

	const milestones = [
		isAi
			? { key: 'questions', icon: <RobotOutlined />, label: __('Generate questions', 'pressprimer-quiz') }
			: { key: 'questions', icon: <EditOutlined />, label: __('Write a question', 'pressprimer-quiz') },
		{ key: 'quiz', icon: <ProfileOutlined />, label: __('Build the quiz', 'pressprimer-quiz') },
		{ key: 'page', icon: <GlobalOutlined />, label: __('Put it on a page', 'pressprimer-quiz') },
		{ key: 'take', icon: <PlayCircleOutlined />, label: __('Take it', 'pressprimer-quiz') },
		{ key: 'results', icon: <BarChartOutlined />, label: __('See your result', 'pressprimer-quiz') },
	];

	return (
		<TourModal
			className={`ppq-onboarding-modal--welcome${phone ? ' ppq-onboarding-modal--phone' : ''}`}
			labelledBy="ppq-welcome-title"
			onEscape={close}
			initialFocusRef={startButtonRef}
		>
			<button
				type="button"
				className="ppq-onboarding-modal__close"
				onClick={close}
				aria-label={__('Close the tour', 'pressprimer-quiz')}
			>
				<CloseOutlined />
			</button>

			{(logoUrl || mascotUrl) && (
				<div className={`ppq-onboarding-hero${mascotUrl ? '' : ' ppq-onboarding-hero--plain'}`}>
					{logoUrl && (
						<img
							src={logoUrl}
							alt={pluginName}
							className="ppq-onboarding-hero__logo"
						/>
					)}
					{mascotUrl && (
						<span className="ppq-onboarding-hero__mascot-wrap">
							<img src={mascotUrl} alt="" className="ppq-onboarding-hero__mascot" />
						</span>
					)}
				</div>
			)}

			<div className="ppq-onboarding-modal__body">
				<h1 id="ppq-welcome-title" className="ppq-onboarding-modal__title">
					{title}
				</h1>

				{phone ? (
					<>
						<p className="ppq-onboarding-modal__content">
							{sprintf(
								/* translators: %s: the plugin's name, e.g. PressPrimer Quiz. */
								__('The setup tour walks you through building a real quiz, and it needs a bigger screen than a phone. Open %s on a computer and it’ll be waiting for you.', 'pressprimer-quiz'),
								pluginName
							)}
						</p>
						<div className="ppq-onboarding-modal__actions">
							<Button
								ref={startButtonRef}
								type="primary"
								size="large"
								onClick={onHide}
								className="ppq-onboarding-modal__start-btn"
							>
								{__('Got it', 'pressprimer-quiz')}
							</Button>
						</div>
					</>
				) : (
					<>
						<p className="ppq-onboarding-modal__content">{content}</p>

						<ol className="ppq-roadmap" aria-label={__("What you'll do", 'pressprimer-quiz')}>
							{milestones.map((milestone, index) => (
								<li key={milestone.key} className="ppq-roadmap__item" style={{ '--ppq-roadmap-index': index }}>
									<span className="ppq-roadmap__icon" aria-hidden="true">{milestone.icon}</span>
									<span className="ppq-roadmap__label">{milestone.label}</span>
								</li>
							))}
						</ol>

						<div className="ppq-onboarding-modal__actions">
							<Button
								ref={startButtonRef}
								type="primary"
								size="large"
								onClick={() => onStart(path)}
								className="ppq-onboarding-modal__start-btn"
							>
								{__("Let's Go!", 'pressprimer-quiz')}
							</Button>

							{onSetUpAi && (
								<div className="ppq-onboarding-ai-offer">
									<span className="ppq-onboarding-ai-offer__icon" aria-hidden="true"><RobotOutlined /></span>
									<span className="ppq-onboarding-ai-offer__text">
										<strong>{__('Have an OpenAI or Anthropic API key?', 'pressprimer-quiz')}</strong>
										{__('Set it up first and the tour will generate your questions with AI. The provider bills you for what you use.', 'pressprimer-quiz')}
										<Button type="link" onClick={onSetUpAi} className="ppq-onboarding-ai-offer__button">
											{__('Set up AI first', 'pressprimer-quiz')}
											<RightOutlined />
										</Button>
									</span>
								</div>
							)}

							<Button
								type="link"
								onClick={close}
								className="ppq-onboarding-modal__skip-btn"
							>
								{__('Maybe later', 'pressprimer-quiz')}
							</Button>

							<div className="ppq-onboarding-modal__checkbox">
								<Checkbox checked={dontShowAgain} onChange={(e) => setDontShowAgain(e.target.checked)}>
									{__("Don't show this again", 'pressprimer-quiz')}
								</Checkbox>
							</div>
						</div>
					</>
				)}
			</div>
		</TourModal>
	);
};

export default WelcomeModal;
