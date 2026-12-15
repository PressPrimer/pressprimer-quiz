/**
 * Dashboard - Main Component
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Spin,
	Alert,
} from 'antd';

import StatsCards from './StatsCards';
import ActivityChart from './ActivityChart';
import PopularQuizzes from './PopularQuizzes';
import QuickActions from './QuickActions';
import RecentActivity from './RecentActivity';
import EmailCourseCard from './EmailCourseCard';

/**
 * Dashboard Component
 *
 * @param {Object} props Component props
 * @param {Object} props.initialData Initial dashboard data from PHP
 */
const Dashboard = ({ initialData = {} }) => {
	const [stats, setStats] = useState(null);
	const [recentAttempts, setRecentAttempts] = useState([]);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState(null);

	// Fetch dashboard data
	useEffect(() => {
		const fetchData = async () => {
			try {
				setLoading(true);

				// Fetch stats and recent attempts in parallel
				const [statsResponse, attemptsResponse] = await Promise.all([
					apiFetch({ path: '/ppq/v1/statistics/dashboard' }),
					apiFetch({ path: '/ppq/v1/statistics/attempts?per_page=10' }),
				]);

				if (statsResponse.success) {
					setStats(statsResponse.data);
				}

				if (attemptsResponse.success) {
					setRecentAttempts(attemptsResponse.data.items || []);
				}

				setError(null);
			} catch (err) {
				setError(err.message || __('Failed to load dashboard data.', 'pressprimer-quiz'));
			} finally {
				setLoading(false);
			}
		};

		fetchData();
	}, []);

	/**
	 * Launch the onboarding tour
	 *
	 * The tour decides: a tour closed partway continues where it stood,
	 * otherwise it starts fresh.
	 */
	const handleLaunchTour = useCallback(() => {
		if (typeof window.pressprimerQuizLaunchOnboarding === 'function') {
			window.pressprimerQuizLaunchOnboarding();
		}
	}, []);

	// Whether the tour button continues a tour closed partway (its label
	// says so). Read after mount, when the tour's data is on the page, and
	// again whenever the tour closes.
	const [tourResumable, setTourResumable] = useState(false);
	useEffect(() => {
		const isResumable = (stepId) => !!stepId && !['welcome', 'complete'].includes(stepId);
		setTourResumable(isResumable(window.pressprimerQuizOnboardingData?.state?.step_id));

		const onClosed = (event) => setTourResumable(isResumable(event.detail?.step_id));
		document.addEventListener('ppq-onboarding-closed', onClosed);
		return () => document.removeEventListener('ppq-onboarding-closed', onClosed);
	}, []);

	// Get the plugin URL and teacher flag from localized data
	const dashboardData = window.pressprimerQuizDashboardData || {};
	const pluginUrl = dashboardData.pluginUrl || '';
	const isTeacher = dashboardData.isTeacher || false;

	// White-label branding support
	const pluginName = dashboardData.pluginName || 'PressPrimer Quiz';
	const dashboardLogo = dashboardData.dashboardLogo || `${pluginUrl}assets/images/PressPrimer-Logo-White.svg`;
	const welcomeText = dashboardData.welcomeText || __('Welcome to PressPrimer Quiz! Here\'s an overview of recent quiz activity.', 'pressprimer-quiz');

	return (
		<div className="ppq-dashboard-container">
			{/* Header */}
			<div className="ppq-dashboard-header">
				<div className="ppq-dashboard-header-content">
					<img
						src={dashboardLogo}
						alt={pluginName}
						className="ppq-dashboard-logo"
					/>
					<p>{welcomeText}</p>
				</div>
			</div>

			{/* Main Content */}
			{error && (
				<Alert
					message={__('Error', 'pressprimer-quiz')}
					description={error}
					type="error"
					showIcon
					style={{ marginBottom: 24 }}
				/>
			)}

			<Spin spinning={loading} tip={__('Loading...', 'pressprimer-quiz')}>
				<div className="ppq-dashboard-content">
					{/* Top Row: Stats Cards (2 cols) + Quick Actions (1 col) */}
					<div className="ppq-dashboard-top-row">
						<StatsCards stats={stats} loading={loading} isTeacher={isTeacher} />
						<QuickActions
							urls={initialData.urls || {}}
							onLaunchTour={dashboardData.canUseTour ? handleLaunchTour : null}
							tourResumable={tourResumable}
						/>
					</div>

					{/* Activity Chart */}
					<ActivityChart loading={loading} />

					{/* Main Grid */}
					<div className="ppq-dashboard-grid">
						{/* Left Column */}
						<div className="ppq-dashboard-main">
							{/* Recent Activity */}
							<RecentActivity
								attempts={recentAttempts}
								loading={loading}
							/>
						</div>

						{/* Right Column */}
						<div className="ppq-dashboard-sidebar">
							{/* Popular Quizzes */}
							<PopularQuizzes
								quizzes={stats?.popular_quizzes || []}
								loading={loading}
							/>

							{/* The email sign-up (admins; one ask at a time) */}
							<EmailCourseCard optin={dashboardData.emailOptin || {}} />
						</div>
					</div>
				</div>
			</Spin>
		</div>
	);
};

export default Dashboard;
