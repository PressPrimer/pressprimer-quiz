/**
 * EmailAskSlot Component
 *
 * The email sign-up on the tour's finish, after the admin has built and
 * taken their quiz. The server decides whether it shows (not after an
 * answer anywhere, not under white-label or with prompts off, not without
 * an intake). Closing the tour is the quiet exit.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import EmailOptinAsk from '../../shared/components/EmailOptinAsk';

/**
 * EmailAskSlot Component
 */
const EmailAskSlot = () => {
	const optin = window.pressprimerQuizOnboardingData?.emailOptin || {};

	if (!optin.eligible) {
		return null;
	}

	return (
		<div className="ppq-onboarding-email-ask">
			<EmailOptinAsk source="wizard" privacyUrl={optin.privacyUrl || ''} />
		</div>
	);
};

export default EmailAskSlot;
