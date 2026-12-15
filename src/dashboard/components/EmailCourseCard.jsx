/**
 * EmailCourseCard Component
 *
 * The Dashboard's quiet surface for the email sign-up: site admins only,
 * one ask at a time (it waits while the setup tour is open or the review
 * notice is due), and gone once the admin has answered anywhere. The X
 * hides this card for good without answering. The server decides whether
 * it shows.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { CloseOutlined } from '@ant-design/icons';
import EmailOptinAsk from '../../shared/components/EmailOptinAsk';

/**
 * EmailCourseCard Component
 *
 * @param {Object} props       Component props.
 * @param {Object} props.optin Server-resolved data: { eligible, privacyUrl }.
 */
const EmailCourseCard = ({ optin = {} }) => {
	const [hidden, setHidden] = useState(false);

	if (!optin.eligible || hidden) {
		return null;
	}

	/**
	 * Dismiss the card: hides this surface for good, without answering
	 */
	const handleDismiss = () => {
		setHidden(true);

		apiFetch({
			path: '/ppq/v1/email-optin',
			method: 'POST',
			data: {
				decision: 'dismiss',
				source: 'dashboard-card',
			},
		}).catch(() => {
			// Best effort: the card is already hidden on this page.
		});
	};

	return (
		<div className="ppq-dashboard-card ppq-dashboard-email-card">
			<button
				type="button"
				className="ppq-dashboard-email-card__dismiss"
				onClick={handleDismiss}
				aria-label={__('Dismiss the email sign-up', 'pressprimer-quiz')}
			>
				<CloseOutlined />
			</button>

			<EmailOptinAsk source="dashboard-card" privacyUrl={optin.privacyUrl || ''} />
		</div>
	);
};

export default EmailCourseCard;
