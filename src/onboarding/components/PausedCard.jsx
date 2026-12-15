/**
 * PausedCard Component
 *
 * A tour in progress, on a phone-sized screen: the tour needs a computer,
 * and picks up there at the same step. The X hides it for this visit.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { __, sprintf } from '@wordpress/i18n';
import { CloseOutlined } from '@ant-design/icons';
import ProgressBar from './ProgressBar';

/**
 * PausedCard Component
 *
 * @param {Object}   props             Component props.
 * @param {string}   props.title       The current step's title.
 * @param {number}   props.currentStep Current step number.
 * @param {number}   props.totalSteps  Total step count.
 * @param {string}   props.pluginName  The plugin's name (white-label aware).
 * @param {Function} props.onClose     Hide it for this visit.
 */
const PausedCard = ({ title, currentStep, totalSteps, pluginName, onClose }) => (
	<div className="ppq-paused-card" role="region" aria-label={__('Setup tour', 'pressprimer-quiz')}>
		<div className="ppq-tooltip__header">
			<span className="ppq-tooltip__eyebrow">
				{sprintf(
					/* translators: 1: current step number, 2: total number of steps, 3: the step's title */
					__('Step %1$d of %2$d · %3$s', 'pressprimer-quiz'),
					currentStep,
					totalSteps,
					title
				)}
			</span>
			<button
				type="button"
				className="ppq-tooltip__close"
				onClick={onClose}
				aria-label={__('Hide the setup tour', 'pressprimer-quiz')}
			>
				<CloseOutlined />
			</button>
		</div>
		<ProgressBar currentStep={currentStep} totalSteps={totalSteps} />
		<p className="ppq-paused-card__title">{__('Setup tour paused', 'pressprimer-quiz')}</p>
		<p className="ppq-paused-card__text">
			{sprintf(
				/* translators: %s: the plugin's name, e.g. PressPrimer Quiz. */
				__('It needs a bigger screen. Open %s on a computer to pick up where you left off.', 'pressprimer-quiz'),
				pluginName
			)}
		</p>
	</div>
);

export default PausedCard;
