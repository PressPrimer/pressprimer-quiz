/**
 * Tooltip Component
 *
 * The spotlight steps' card: where the admin is in the tour, what this
 * step asks, a numbered checklist that ticks itself off as they work (the
 * current row says how to do it; on another screen the first rows are the
 * way there), whether the step moves on by itself, and the step's buttons.
 * The X (or Escape inside the card) closes the tour. After the admin moves
 * with the card's own buttons, focus lands on the new card's title. It sits
 * beside the framed target (see placement.js), or docks in a corner when
 * there's no target in view.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from 'antd';
import {
	AimOutlined,
	CheckCircleFilled,
	CheckOutlined,
	CloseOutlined,
	LeftOutlined,
	RightOutlined,
	SyncOutlined,
	WarningOutlined,
} from '@ant-design/icons';
import ProgressBar from './ProgressBar';
import ResumedNote from './ResumedNote';
import { findAllTargets } from '../dom';
import { dock, place } from '../placement';

/**
 * Where typing starts in a text field: its first lines, on the left
 *
 * @param {Element} element The field (or its editor frame).
 * @return {Object} Rect { left, top, width, height }.
 */
const typingStart = (element) => {
	const rect = element.getBoundingClientRect();

	return {
		left: rect.left,
		top: rect.top,
		width: Math.min(rect.width, Math.max(240, rect.width / 2)),
		height: Math.min(rect.height, 110),
	};
};

/**
 * Tooltip Component
 *
 * @param {Object}      props                    Component props
 * @param {Object|null} props.frame              Framed target rect, or null (docked)
 * @param {string}      props.targetKey          Identifies the target (a new one retries the full card)
 * @param {boolean}     props.compact            No body copy or last-step message
 * @param {boolean}     props.docked             Dock in a corner even with a target
 * @param {boolean}     props.offscreen          The target is scrolled out of view
 * @param {Function}    props.onShowMe           Scroll the target into view
 * @param {string}      props.title              Step title
 * @param {string}      props.content            Step body
 * @param {Object[]}    props.tasks              Checklist rows { id, label, hint, done, active }
 * @param {string}      props.justDone           Message for the step just completed
 * @param {Object|null} props.resumed            { onStartOver }: relaunched where the admin left off
 * @param {string}      props.position           Preferred side (top, bottom, left, right)
 * @param {string}      props.keepVisible        Controls the card mustn't cover when it docks
 * @param {string}      props.typeAt             A text field whose first lines it mustn't cover
 * @param {number}      props.currentStep        Current step number
 * @param {number}      props.totalSteps         Total number of steps
 * @param {string}      props.autoNote           The step moves on by itself: when ('' for none)
 * @param {string}      props.alert              A warning from the screen (a refused key; '' for none)
 * @param {Object|null} props.altAction          { label, onClick }: another way on
 * @param {Function}    props.onTaskClick        Point at a checklist row's target
 * @param {Function}    props.onPrev             Previous step handler (null: no Back)
 * @param {Function}    props.onNext             Next step handler (null: no Next)
 * @param {Function}    props.onClose            Close handler
 * @param {boolean}     props.focusOnShow        Move focus to the card once it's placed
 * @param {Function}    props.onFocused          Called after that
 */
const Tooltip = ({
	frame,
	targetKey = '',
	compact = false,
	docked = false,
	offscreen = false,
	onShowMe,
	title,
	content,
	tasks = [],
	justDone = '',
	resumed = null,
	position = 'bottom',
	keepVisible = '',
	typeAt = '',
	currentStep,
	totalSteps,
	autoNote = '',
	alert = '',
	altAction = null,
	onTaskClick,
	onPrev,
	onNext,
	onClose,
	focusOnShow = false,
	onFocused,
}) => {
	const tooltipRef = useRef(null);
	const titleRef = useRef(null);
	const [size, setSize] = useState(null);
	// The full card had no room beside the target: the compact one tries.
	const [autoCompact, setAutoCompact] = useState(false);
	const isCompact = compact || autoCompact;

	useEffect(() => {
		setAutoCompact(false);
	}, [targetKey]);

	/**
	 * Measure the card, and again whenever it resizes (its content changes
	 * as the checklist ticks)
	 */
	useLayoutEffect(() => {
		const node = tooltipRef.current;
		if (!node) {
			return undefined;
		}

		const measureCard = () => {
			const { width, height } = node.getBoundingClientRect();
			setSize((prev) =>
				prev && Math.round(prev.width) === Math.round(width) && Math.round(prev.height) === Math.round(height)
					? prev
					: { width, height }
			);
		};

		measureCard();

		if (typeof window.ResizeObserver === 'undefined') {
			return undefined;
		}

		const observer = new window.ResizeObserver(measureCard);
		observer.observe(node);

		return () => observer.disconnect();
	}, []);

	let placement = null;
	if (size) {
		// Read on every render: the frame re-renders the card as the page scrolls.
		const avoid = [
			...(keepVisible ? findAllTargets(keepVisible).map((element) => element.getBoundingClientRect()) : []),
			...(typeAt ? findAllTargets(typeAt).map(typingStart) : []),
		];
		placement = frame && !docked ? place(frame, size, position, avoid) : dock(frame, size, avoid);
	}

	const needsCompact = !!placement && 'dock' === placement.side && !!frame && !docked && !isCompact;

	useLayoutEffect(() => {
		if (needsCompact) {
			setAutoCompact(true);
		}
	}, [needsCompact]);

	const vertical = placement && ('top' === placement.side || 'bottom' === placement.side);
	const shown = !!placement && !needsCompact;

	/**
	 * Escape inside the card closes the tour (anywhere else it belongs to
	 * the screen: its menus, its modals)
	 */
	useEffect(() => {
		const node = tooltipRef.current;
		if (!node || !onClose) {
			return undefined;
		}

		const onKeyDown = (e) => {
			if ('Escape' === e.key) {
				e.stopPropagation();
				onClose();
			}
		};

		node.addEventListener('keydown', onKeyDown);
		return () => node.removeEventListener('keydown', onKeyDown);
	}, [onClose]);

	/**
	 * Focus the card when the admin moved here with its buttons (theirs
	 * went with the old card)
	 */
	useEffect(() => {
		if (!focusOnShow || !shown || !titleRef.current) {
			return;
		}

		titleRef.current.focus({ preventScroll: true });
		if (onFocused) {
			onFocused();
		}
	}, [focusOnShow, shown, onFocused]);

	// Hidden until placed (and while it switches to the compact card).
	const style = placement && !needsCompact
		? { top: placement.top, left: placement.left, opacity: 1 }
		: { top: 0, left: 0, opacity: 0 };

	return (
		<div
			ref={tooltipRef}
			className={`ppq-tooltip ppq-tooltip--${placement && !needsCompact ? placement.side : 'measuring'}${isCompact ? ' ppq-tooltip--compact' : ''}`}
			style={style}
			role="dialog"
			aria-modal="false"
			aria-labelledby="ppq-tooltip-title"
		>
			{placement && !needsCompact && null !== placement.arrow && (
				<div
					className={`ppq-tooltip__arrow ppq-tooltip__arrow--${placement.side}`}
					style={vertical ? { left: placement.arrow - 7 } : { top: placement.arrow - 7 }}
				/>
			)}

			<div className="ppq-tooltip__header">
				<span className="ppq-tooltip__eyebrow">
					{sprintf(
						/* translators: 1: current step number, 2: total number of steps */
						__('Step %1$d of %2$d', 'pressprimer-quiz'),
						currentStep,
						totalSteps
					)}
				</span>
				{onClose && (
					<button
						type="button"
						className="ppq-tooltip__close"
						onClick={onClose}
						aria-label={__('Close the tour', 'pressprimer-quiz')}
					>
						<CloseOutlined />
					</button>
				)}
			</div>

			<ProgressBar currentStep={currentStep} totalSteps={totalSteps} />

			{resumed && <ResumedNote onStartOver={resumed.onStartOver} />}

			{justDone && !isCompact && (
				<div className="ppq-tooltip__done" role="status">
					<CheckCircleFilled />
					<span>{justDone}</span>
				</div>
			)}

			<div className="ppq-tooltip__content">
				{title && (
					<h4 className="ppq-tooltip__title" id="ppq-tooltip-title" ref={titleRef} tabIndex={-1}>
						{title}
					</h4>
				)}
				{content && !isCompact && <div className="ppq-tooltip__body">{content}</div>}
			</div>

			{tasks.length > 0 && (
				<ol className="ppq-tasks" aria-label={__('What to do', 'pressprimer-quiz')}>
					{tasks.map((task, index) => (
						<li
							key={task.id}
							className={`ppq-task${task.done ? ' ppq-task--done' : ''}${task.active ? ' ppq-task--active' : ''}`}
						>
							<button
								type="button"
								className="ppq-task__button"
								onClick={() => onTaskClick && onTaskClick(task.id)}
								aria-current={task.active ? 'step' : undefined}
							>
								<span className="ppq-task__mark" aria-hidden="true">
									{task.done ? <CheckOutlined /> : index + 1}
								</span>
								<span className="ppq-task__text">
									<span className="ppq-task__label">{task.label}</span>
									{task.active && !task.done && task.hint && (
										<span className="ppq-task__hint">{task.hint}</span>
									)}
								</span>
								<span className="screen-reader-text">
									{task.done ? __('(done)', 'pressprimer-quiz') : ''}
								</span>
							</button>
						</li>
					))}
				</ol>
			)}

			{alert && (
				<p className="ppq-tooltip__alert" role="alert">
					<WarningOutlined aria-hidden="true" />
					<span>{alert}</span>
				</p>
			)}

			{autoNote && (
				<p className="ppq-tooltip__auto">
					<SyncOutlined aria-hidden="true" />
					<span>{autoNote}</span>
				</p>
			)}

			{(offscreen || altAction) && (
				<div className="ppq-tooltip__extras">
					{offscreen && (
						<Button size="small" icon={<AimOutlined />} onClick={onShowMe} className="ppq-tooltip__show-me">
							{__('Show me', 'pressprimer-quiz')}
						</Button>
					)}
					{altAction && (
						<Button type="link" size="small" onClick={altAction.onClick} className="ppq-tooltip__alt">
							{altAction.label}
							<RightOutlined />
						</Button>
					)}
				</div>
			)}

			<div className="ppq-tooltip__navigation">
				<div className="ppq-tooltip__nav-left">
					{onPrev && (
						<Button type="text" icon={<LeftOutlined />} onClick={onPrev} size="small">
							{__('Back', 'pressprimer-quiz')}
						</Button>
					)}
				</div>

				<div className="ppq-tooltip__nav-right">
					{onNext && (
						<Button type="primary" onClick={onNext} size="small">
							{__('Next', 'pressprimer-quiz')}
							<RightOutlined />
						</Button>
					)}
				</div>
			</div>
		</div>
	);
};

export default Tooltip;
