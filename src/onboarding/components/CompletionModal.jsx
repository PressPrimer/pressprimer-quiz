/**
 * Completion Modal Component
 *
 * The tour's finish: a celebration, and where to go next: the video
 * tutorials, the knowledge base, and question banks (knowledge base links
 * tagged utm_campaign=onboarding). The X, Close Tour and Escape finish it.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from 'antd';
import { CheckCircleFilled, CloseOutlined, DatabaseOutlined, ExportOutlined, ReadOutlined, YoutubeOutlined } from '@ant-design/icons';
import TourModal from './TourModal';
import Confetti from './Confetti';

/**
 * CompletionModal Component
 *
 * @param {Object}   props            Component props
 * @param {string}   props.title      Modal title
 * @param {Object}   props.run        Run record (attempt_id says whether they took it)
 * @param {Function} props.onComplete Complete tour callback
 */
const CompletionModal = ({ title, run = {}, onComplete }) => {
	const data = window.pressprimerQuizOnboardingData || {};
	const links = data.links || {};
	const mascotUrl = data.mascots?.celebrate || '';
	const completeButtonRef = useRef(null);

	const nextSteps = [
		{
			key: 'videos',
			icon: <YoutubeOutlined />,
			label: __('Watch the video tutorials', 'pressprimer-quiz'),
			url: links.videos,
		},
		{
			key: 'kb',
			icon: <ReadOutlined />,
			label: __('Browse the knowledge base', 'pressprimer-quiz'),
			url: links.kb,
		},
		{
			key: 'banks',
			icon: <DatabaseOutlined />,
			label: __('Build quizzes that draw from question banks', 'pressprimer-quiz'),
			url: links.banks,
		},
	].filter((item) => item.url);

	// Under white-label there are no links to point to.
	let content = run.attempt_id
		? __('You built a quiz, put it on a page, and took it.', 'pressprimer-quiz')
		: __('You built a quiz and put it on a page.', 'pressprimer-quiz');
	if (nextSteps.length) {
		content = run.attempt_id
			? __('You built a quiz, put it on a page, and took it. Where to go next:', 'pressprimer-quiz')
			: __('You built a quiz and put it on a page. Where to go next:', 'pressprimer-quiz');
	}

	return (
		<TourModal
			className="ppq-onboarding-modal--complete"
			labelledBy="ppq-complete-title"
			onEscape={onComplete}
			initialFocusRef={completeButtonRef}
		>
			<Confetti />

			<button
				type="button"
				className="ppq-onboarding-modal__close"
				onClick={onComplete}
				aria-label={__('Close the tour', 'pressprimer-quiz')}
			>
				<CloseOutlined />
			</button>

			{mascotUrl ? (
				<span className="ppq-onboarding-modal__mascot-wrap">
					<img src={mascotUrl} alt="" className="ppq-onboarding-modal__mascot" />
				</span>
			) : (
				<div className="ppq-onboarding-modal__icon ppq-onboarding-modal__icon--success" aria-hidden="true">
					<CheckCircleFilled />
				</div>
			)}

			<h1 id="ppq-complete-title" className="ppq-onboarding-modal__title">
				{title}
			</h1>

			<p className="ppq-onboarding-modal__content">{content}</p>

			{nextSteps.length > 0 && (
				<ul className="ppq-next-steps">
					{nextSteps.map((item) => (
						<li key={item.key}>
							<a className="ppq-next-steps__link" href={item.url} target="_blank" rel="noopener noreferrer">
								<span className="ppq-next-steps__icon" aria-hidden="true">{item.icon}</span>
								<span className="ppq-next-steps__label">{item.label}</span>
								<ExportOutlined className="ppq-next-steps__external" aria-hidden="true" />
								<span className="screen-reader-text">{__('(opens in a new tab)', 'pressprimer-quiz')}</span>
							</a>
						</li>
					))}
				</ul>
			)}

			<div className="ppq-onboarding-modal__actions">
				<Button
					ref={completeButtonRef}
					type="primary"
					size="large"
					onClick={onComplete}
					className="ppq-onboarding-modal__complete-btn"
				>
					{__('Close Tour', 'pressprimer-quiz')}
				</Button>
			</div>
		</TourModal>
	);
};

export default CompletionModal;
