/**
 * TourModal Component
 *
 * The overlay and dialog the tour's modal steps share: focus moves in on
 * open, Tab stays inside, Escape runs the step's exit, and focus returns
 * to where it was on close.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { useEffect, useRef } from '@wordpress/element';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * TourModal Component
 *
 * @param {Object}   props                 Component props.
 * @param {string}   props.className       Extra class for the dialog.
 * @param {string}   props.labelledBy      ID of the dialog's title.
 * @param {Function} props.onEscape        Called on Escape.
 * @param {Object}   props.initialFocusRef Ref of the element to focus first.
 * @param {*}        props.children        Dialog content.
 */
const TourModal = ({ className = '', labelledBy, onEscape, initialFocusRef, children }) => {
	const dialogRef = useRef(null);
	const escapeRef = useRef(onEscape);
	escapeRef.current = onEscape;

	/**
	 * Focus in, lock the page's scroll, and give focus back on close
	 */
	useEffect(() => {
		const ownerDocument = dialogRef.current ? dialogRef.current.ownerDocument : document;
		const previous = ownerDocument.activeElement;
		const first = initialFocusRef?.current || dialogRef.current?.querySelector(FOCUSABLE);

		if (first && typeof first.focus === 'function') {
			first.focus();
		}

		document.body.style.overflow = 'hidden';

		return () => {
			document.body.style.overflow = '';
			if (previous && typeof previous.focus === 'function' && ownerDocument.contains(previous)) {
				previous.focus();
			}
		};
		// Mount only.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, []);

	/**
	 * Escape, and keep Tab inside the dialog
	 */
	useEffect(() => {
		const onKeyDown = (e) => {
			if ('Escape' === e.key) {
				// An Ant popover or dropdown opened from the dialog closes first.
				if (document.querySelector('.ant-tooltip:not(.ant-tooltip-hidden), .ant-dropdown:not(.ant-dropdown-hidden)')) {
					return;
				}
				if (escapeRef.current) {
					escapeRef.current();
				}
				return;
			}

			if ('Tab' !== e.key || !dialogRef.current) {
				return;
			}

			const focusable = [...dialogRef.current.querySelectorAll(FOCUSABLE)].filter((node) => node.getClientRects().length);
			if (!focusable.length) {
				return;
			}

			const first = focusable[0];
			const last = focusable[focusable.length - 1];
			const active = dialogRef.current.ownerDocument.activeElement;

			if (e.shiftKey && active === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && active === last) {
				e.preventDefault();
				first.focus();
			} else if (!dialogRef.current.contains(active)) {
				e.preventDefault();
				first.focus();
			}
		};

		document.addEventListener('keydown', onKeyDown);
		return () => document.removeEventListener('keydown', onKeyDown);
	}, []);

	return (
		<div className="ppq-onboarding-overlay">
			<div
				ref={dialogRef}
				className={`ppq-onboarding-modal ${className}`}
				role="dialog"
				aria-modal="true"
				aria-labelledby={labelledBy}
			>
				{children}
			</div>
		</div>
	);
};

export default TourModal;
