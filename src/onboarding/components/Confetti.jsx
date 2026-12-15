/**
 * Confetti Component
 *
 * A one-off burst for the tour's finish. CSS only; nothing renders when the
 * admin prefers reduced motion.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

import { useMemo } from '@wordpress/element';

const COLORS = ['#14b8a6', '#0d9488', '#f59e0b', '#3b82f6', '#ec4899', '#84cc16', '#a855f7'];
const PIECES = 70;

/**
 * Confetti Component
 */
const Confetti = () => {
	const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	const pieces = useMemo(
		() =>
			Array.from({ length: PIECES }, (_, index) => ({
				key: index,
				style: {
					left: `${Math.random() * 100}%`,
					background: COLORS[index % COLORS.length],
					animationDelay: `${Math.random() * 0.6}s`,
					animationDuration: `${2.4 + Math.random() * 1.8}s`,
					'--ppq-confetti-drift': `${Math.round((Math.random() - 0.5) * 220)}px`,
					'--ppq-confetti-spin': `${Math.round(360 + Math.random() * 720)}deg`,
					width: `${6 + Math.round(Math.random() * 6)}px`,
					height: `${8 + Math.round(Math.random() * 8)}px`,
					borderRadius: index % 3 === 0 ? '50%' : '2px',
				},
			})),
		[]
	);

	if (reduceMotion) {
		return null;
	}

	return (
		<div className="ppq-confetti" aria-hidden="true">
			{pieces.map((piece) => (
				<span key={piece.key} className="ppq-confetti__piece" style={piece.style} />
			))}
		</div>
	);
};

export default Confetti;
