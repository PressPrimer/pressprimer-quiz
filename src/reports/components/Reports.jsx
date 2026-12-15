/**
 * Reports - Main Index Component
 *
 * Shows overview stats and available reports grid.
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { debugError } from '../../utils/debug';
import { Spin, Alert, Card, Row, Col, Button, Tooltip } from 'antd';
import {
	TrophyOutlined,
	ClockCircleOutlined,
	RocketOutlined,
	BarChartOutlined,
	LineChartOutlined,
	PieChartOutlined,
	FundOutlined,
	DashboardOutlined,
	AuditOutlined,
	SafetyCertificateOutlined,
	ExperimentOutlined,
	DeleteOutlined,
	SwapOutlined,
	TeamOutlined,
	EyeOutlined,
	LockOutlined,
} from '@ant-design/icons';

import OverviewCards from './OverviewCards';

/**
 * Map icon type string to component.
 *
 * Addons can use these icon types in their report definitions.
 */
const ICON_MAP = {
	TrophyOutlined: <TrophyOutlined />,
	ClockCircleOutlined: <ClockCircleOutlined />,
	RocketOutlined: <RocketOutlined />,
	BarChartOutlined: <BarChartOutlined />,
	LineChartOutlined: <LineChartOutlined />,
	PieChartOutlined: <PieChartOutlined />,
	FundOutlined: <FundOutlined />,
	DashboardOutlined: <DashboardOutlined />,
	AuditOutlined: <AuditOutlined />,
	SafetyCertificateOutlined: <SafetyCertificateOutlined />,
	ExperimentOutlined: <ExperimentOutlined />,
	DeleteOutlined: <DeleteOutlined />,
	SwapOutlined: <SwapOutlined />,
	TeamOutlined: <TeamOutlined />,
	EyeOutlined: <EyeOutlined />,
};

/**
 * Reports Component
 *
 * @param {Object} props Component props
 * @param {Object} props.initialData Initial data from PHP
 */
const Reports = ({ initialData = {} }) => {
	const [overviewStats, setOverviewStats] = useState(null);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState(null);

	// Fetch overview stats (all time for index page)
	const fetchOverviewStats = async () => {
		try {
			const response = await apiFetch({
				path: '/ppq/v1/statistics/overview',
			});

			if (response.success) {
				setOverviewStats(response.data);
			}
		} catch (err) {
			debugError('Failed to fetch overview stats:', err);
			setError(err.message || __('Failed to load overview statistics.', 'pressprimer-quiz'));
		}
	};

	// Initial data fetch
	useEffect(() => {
		const fetchData = async () => {
			setLoading(true);
			await fetchOverviewStats();
			setLoading(false);
		};

		fetchData();
	}, []);

	// Core reports
	const coreReports = [
		{
			key: 'quiz-performance',
			title: __('Quiz Performance', 'pressprimer-quiz'),
			description: __('See how each quiz is performing with attempt counts, average scores, and pass rates.', 'pressprimer-quiz'),
			icon: <TrophyOutlined />,
			color: '#faad14',
			available: true,
			href: 'admin.php?page=pressprimer-quiz-reports&report=quiz-performance',
		},
		{
			key: 'recent-attempts',
			title: __('Recent Attempts', 'pressprimer-quiz'),
			description: __('View individual student quiz attempts with scores, status, and detailed breakdowns.', 'pressprimer-quiz'),
			icon: <ClockCircleOutlined />,
			color: '#1890ff',
			available: true,
			href: 'admin.php?page=pressprimer-quiz-reports&report=recent-attempts',
		},
	];

	// Addon reports from localized data - map iconType to actual icon components
	const rawAddonReports = window.pressprimerQuizReportsData?.addonReports || [];
	const addonReports = Array.isArray(rawAddonReports)
		? rawAddonReports
			.filter((report) => report && typeof report === 'object')
			.map((report) => ({
				...report,
				icon: ICON_MAP[report.iconType] || <BarChartOutlined />,
			}))
		: [];

	// Premium report catalog (with lock state) from PHP. Drives a stable order:
	// active-tier reports pull their real (capability-correct) card from
	// addonReports; inactive-tier reports render a locked upgrade card in place,
	// so the grid does not reflow when an addon is activated.
	const premiumCatalog = Array.isArray(
		window.pressprimerQuizReportsData?.premiumReports
	)
		? window.pressprimerQuizReportsData.premiumReports
		: [];

	const addonByKey = {};
	addonReports.forEach((report) => {
		if (report && report.key) {
			addonByKey[report.key] = report;
		}
	});

	const catalogKeys = new Set();
	const premiumCards = [];
	premiumCatalog.forEach((entry) => {
		if (!entry || !entry.key) {
			return;
		}
		catalogKeys.add(entry.key);

		if (entry.locked) {
			premiumCards.push({
				...entry,
				available: false,
				icon: ICON_MAP[entry.iconType] || <BarChartOutlined />,
			});
		} else if (addonByKey[entry.key]) {
			// Tier active: use the real card the addon registered.
			premiumCards.push(addonByKey[entry.key]);
		}
		// Tier active but no card for this user (capability) — skip silently.
	});

	// Any active addon reports not covered by the catalog (forward-compat).
	const extraAddonReports = addonReports.filter(
		(report) => report && report.key && !catalogKeys.has(report.key)
	);

	// Combine: core reports + ordered premium cards + any extras.
	const reports = [...coreReports, ...premiumCards, ...extraAddonReports];

	// Get the plugin URL and mascot from localized data
	const pluginUrl = window.pressprimerQuizReportsData?.pluginUrl || '';
	const reportsMascot = window.pressprimerQuizReportsData?.reportsMascot ||
		`${pluginUrl}assets/images/reports-mascot.png`;

	return (
		<div className="ppq-reports-container">
			{/* Header */}
			<div className="ppq-reports-header">
				<div className="ppq-reports-header-content">
					<h1>{__('Reports', 'pressprimer-quiz')}</h1>
					<p>{__('View quiz performance and student results.', 'pressprimer-quiz')}</p>
				</div>
				<img
					src={reportsMascot}
					alt=""
					className="ppq-reports-header-mascot"
				/>
			</div>

			{/* Error Alert */}
			{error && (
				<Alert
					message={__('Error', 'pressprimer-quiz')}
					description={error}
					type="error"
					showIcon
					closable
					onClose={() => setError(null)}
					style={{ marginBottom: 24 }}
				/>
			)}

			<Spin spinning={loading} tip={__('Loading...', 'pressprimer-quiz')}>
				<div className="ppq-reports-content">
					{/* Overview Cards */}
					<OverviewCards stats={overviewStats} loading={loading} />

					{/* Available Reports Grid */}
					<div className="ppq-reports-section">
						<h2 className="ppq-reports-section-title">
							{__('Available Reports', 'pressprimer-quiz')}
						</h2>
						<Row gutter={[16, 16]}>
							{reports.map((report) => {
								const locked = !!report.locked;
								return (
									<Col key={report.key} xs={24} sm={12} lg={8}>
										<Card
											className={`ppq-report-card${locked ? ' ppq-report-card--locked' : ''}`}
											// The setup tour points at Recent Attempts.
											data-report-key={report.key}
											hoverable={report.available && !locked}
											onClick={() => {
												if (!locked && report.available && report.href) {
													window.location.href = report.href;
												}
											}}
										>
											<div
												className="ppq-report-card-icon"
												style={{ backgroundColor: locked ? '#94a3b8' : report.color }}
											>
												{report.icon}
											</div>
											<div className="ppq-report-card-content">
												<h3 className="ppq-report-card-title">
													{report.title}
													{locked && report.tierName && (
														<Tooltip
															title={sprintf(
																/* translators: %s: premium tier name (Educator, School, or Enterprise). */
																__('Available in the %s add-on', 'pressprimer-quiz'),
																report.tierName
															)}
														>
															<LockOutlined className="ppq-report-card-lock" />
														</Tooltip>
													)}
												</h3>
												<p className="ppq-report-card-description">
													{report.description}
												</p>
												{locked && (
													<div className="ppq-report-card-upsell">
														<span className="ppq-report-card-requires">
															{report.tierName
																? sprintf(
																		/* translators: %s: premium tier name (Educator, School, or Enterprise). */
																		__('Requires the %s add-on.', 'pressprimer-quiz'),
																		report.tierName
																  )
																: __('Requires a premium add-on.', 'pressprimer-quiz')}
														</span>
														<Button
															type="primary"
															size="small"
															href={report.upgradeUrl}
															target="_blank"
															rel="noopener noreferrer"
														>
															{__('Upgrade', 'pressprimer-quiz')}
														</Button>
													</div>
												)}
											</div>
										</Card>
									</Col>
								);
							})}
						</Row>
					</div>
				</div>
			</Spin>
		</div>
	);
};

export default Reports;
