/**
 * ResumedNote Component
 *
 * Shown on the first step after a relaunch that continued where the admin
 * left off: they're back mid-tour, and can start over instead.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { __ } from '@wordpress/i18n';
import { RedoOutlined } from '@ant-design/icons';

/**
 * ResumedNote Component
 *
 * @param {Object}   props             Component props.
 * @param {Function} props.onStartOver Start over from the welcome.
 */
const ResumedNote = ({ onStartOver }) => (
	<div className="ppq-tour-resumed" role="status">
		<span>{__('Welcome back. You’re picking up where you left off.', 'pressprimer-quiz')}</span>
		<button type="button" className="ppq-tour-resumed__restart" onClick={onStartOver}>
			<RedoOutlined aria-hidden="true" />
			{__('Start over', 'pressprimer-quiz')}
		</button>
	</div>
);

export default ResumedNote;
