/**
 * ProgressBar Component
 *
 * The tour's progress: one segment per step, filled up to the current one.
 * Shared by the tooltip, the resume card and the modal steps.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

/**
 * ProgressBar Component
 *
 * @param {Object} props             Component props.
 * @param {number} props.currentStep Current 1-based step.
 * @param {number} props.totalSteps  Total step count.
 */
const ProgressBar = ({ currentStep, totalSteps }) => {
	if (!currentStep || !totalSteps) {
		return null;
	}

	return (
		<div className="ppq-tour-progress" aria-hidden="true">
			{Array.from({ length: totalSteps }, (_, index) => {
				let state = '';
				if (index + 1 < currentStep) {
					state = ' ppq-tour-progress__segment--done';
				} else if (index + 1 === currentStep) {
					state = ' ppq-tour-progress__segment--current';
				}

				return <span key={index} className={`ppq-tour-progress__segment${state}`} />;
			})}
		</div>
	);
};

export default ProgressBar;
