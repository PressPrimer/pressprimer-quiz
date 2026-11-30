/**
 * EmailOptinAsk - the admins' one email ask
 *
 * The onboarding email sign-up, shared by its two surfaces: the setup
 * tour's finish and the Dashboard card (feature 10, ported from
 * Certificate). The rules:
 *
 * - The email field is never pre-filled.
 * - Nothing is sent until the admin clicks the button with a typed, valid
 *   address (the server checks it too).
 * - The disclosure says exactly what's collected (the address, nothing
 *   else) and links the privacy policy.
 * - No decline button: each surface has its own quiet exit (closing the
 *   tour, dismissing the card).
 *
 * The server decides whether a surface may ask
 * (PressPrimer_Quiz_Email_Optin_Service::is_eligible()); this component
 * only renders.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Input } from 'antd';
import { CheckCircleFilled } from '@ant-design/icons';
import './EmailOptinAsk.css';

/**
 * EmailOptinAsk component.
 *
 * @param {Object}   props            Component props.
 * @param {string}   props.source     Surface tag: wizard or dashboard-card.
 * @param {string}   props.privacyUrl Privacy policy URL.
 * @param {Function} props.onAnswered Called with 'opted_in' once the opt-in is recorded.
 */
const EmailOptinAsk = ({ source, privacyUrl = '', onAnswered }) => {
	const [email, setEmail] = useState('');
	const [submitting, setSubmitting] = useState(false);
	const [done, setDone] = useState(false);
	const [error, setError] = useState('');

	/**
	 * Send the opt-in
	 */
	const handleSubmit = async () => {
		if (submitting) {
			return;
		}

		setSubmitting(true);
		setError('');

		try {
			await apiFetch({
				path: '/ppq/v1/email-optin',
				method: 'POST',
				data: {
					decision: 'opt_in',
					source,
					email: email.trim(),
				},
			});

			setDone(true);

			if (onAnswered) {
				onAnswered('opted_in');
			}
		} catch (err) {
			setError(err?.message || __('Something went wrong. Please try again.', 'pressprimer-quiz'));
		} finally {
			setSubmitting(false);
		}
	};

	// Signed up: the confirmation replaces the form.
	if (done) {
		return (
			<div className="ppq-email-ask ppq-email-ask--done" role="status">
				<CheckCircleFilled className="ppq-email-ask__done-icon" aria-hidden="true" />
				<p className="ppq-email-ask__done-text">
					{__('You’re in. Check your inbox.', 'pressprimer-quiz')}
				</p>
			</div>
		);
	}

	return (
		<div className="ppq-email-ask">
			<h3 className="ppq-email-ask__headline">
				{__('Get more out of your quizzes', 'pressprimer-quiz')}
			</h3>

			<p className="ppq-email-ask__body">
				{__('Sign up and we’ll send you tips on building better quizzes, plus occasional product news. Unsubscribe anytime.', 'pressprimer-quiz')}
			</p>

			<div className="ppq-email-ask__field-row">
				<Input
					type="email"
					value={email}
					onChange={(e) => setEmail(e.target.value)}
					onPressEnter={handleSubmit}
					placeholder={__('you@example.com', 'pressprimer-quiz')}
					aria-label={__('Email address', 'pressprimer-quiz')}
					autoComplete="email"
				/>
				<Button type="primary" loading={submitting} onClick={handleSubmit}>
					{__('Sign me up', 'pressprimer-quiz')}
				</Button>
			</div>

			{error && (
				<p className="ppq-email-ask__error" role="alert">
					{error}
				</p>
			)}

			<p className="ppq-email-ask__disclosure">
				{__('We only collect your email address.', 'pressprimer-quiz')}
				{privacyUrl && (
					<>
						{' '}
						<a href={privacyUrl} target="_blank" rel="noopener noreferrer">
							{__('Privacy policy', 'pressprimer-quiz')}
							<span className="screen-reader-text">{__('(opens in a new tab)', 'pressprimer-quiz')}</span>
						</a>
					</>
				)}
			</p>
		</div>
	);
};

export default EmailOptinAsk;
