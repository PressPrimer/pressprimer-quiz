/**
 * Shell application.
 *
 * Owns routing, the nav chrome, built-in states, and accessibility basics
 * (document.title, aria-current, focus-to-heading on route change). Screens
 * render inside the main region. FR-003, FR-006, FR-009, TR-004, TR-006.
 *
 * @package PressPrimer_Quiz
 * @since 3.0.0
 * @since 3.2.0 Remembers a collapsed sidebar in the browser.
 */

import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useHashRoute, navigate } from './router';
import { subscribe } from './registry';
import Sidebar from './components/Sidebar';
import ScreenHost from './components/ScreenHost';
import Icon from './components/Icon';
import { LoggedOut, ZeroScreens } from './components/states';
import type { BootData, ScreenProps } from './types';

/**
 * Where this browser remembers a collapsed sidebar.
 */
const NAV_COLLAPSED_KEY = 'pressprimer_quiz_shell_nav_collapsed';

/**
 * Whether this browser last left the sidebar collapsed.
 *
 * Storage can be unavailable (private windows, blocked site data); the
 * sidebar then starts expanded.
 *
 * @return {boolean} True when collapsed.
 */
function readNavCollapsed(): boolean {
	try {
		return '1' === window.localStorage.getItem( NAV_COLLAPSED_KEY );
	} catch ( error ) {
		return false;
	}
}

/**
 * Remember the sidebar's state in this browser.
 *
 * @param {boolean} collapsed True when collapsed.
 */
function writeNavCollapsed( collapsed: boolean ): void {
	try {
		if ( collapsed ) {
			window.localStorage.setItem( NAV_COLLAPSED_KEY, '1' );
		} else {
			window.localStorage.removeItem( NAV_COLLAPSED_KEY );
		}
	} catch ( error ) {
		// Not remembered; the toggle still works for this visit.
	}
}

/**
 * Re-render the app whenever the screen registry changes (late registrations).
 */
function useRegistryVersion(): void {
	const [ , setVersion ] = useState( 0 );
	useEffect(
		() => subscribe( () => setVersion( ( value ) => value + 1 ) ),
		[]
	);
}

interface ShellAppProps {
	boot: BootData;
}

/**
 * The shell root component.
 *
 * @param {ShellAppProps} props Props.
 * @return {JSX.Element} The shell.
 */
export default function ShellApp( { boot }: ShellAppProps ) {
	useRegistryVersion();

	const route = useHashRoute();
	const [ menuOpen, setMenuOpen ] = useState( false );
	const [ navCollapsed, setNavCollapsed ] = useState( readNavCollapsed );
	const [ announce, setAnnounce ] = useState( '' );
	const headingRef = useRef< HTMLHeadingElement | null >( null );
	const isFirstRoute = useRef( true );

	const manifest = Array.isArray( boot.screens ) ? boot.screens : [];
	const ids = manifest.map( ( screen ) => screen.id );
	const defaultId = ids.indexOf( 'home' ) !== -1 ? 'home' : ids[ 0 ] || '';
	const activeId = route.screenId || defaultId;

	const activeEntry = manifest.find( ( screen ) => screen.id === activeId );
	const activeLabel = activeEntry
		? activeEntry.label
		: __( 'Dashboard', 'pressprimer-quiz' );

	// Title, focus, and live-region announcement on route change.
	useEffect( () => {
		const titleSuffix = boot.branding.productName || boot.branding.siteName;
		document.title = activeLabel + ' – ' + titleSuffix;

		// On the initial render, don't move focus or announce — only react to
		// real route changes. Otherwise the page jumps focus to the heading on
		// load (and briefly outlines it).
		if ( isFirstRoute.current ) {
			isFirstRoute.current = false;
			return;
		}

		if ( headingRef.current ) {
			headingRef.current.focus();
		}
		setAnnounce( activeLabel );
		setMenuOpen( false );
	}, [
		activeId,
		activeLabel,
		boot.branding.productName,
		boot.branding.siteName,
	] );

	// Escape closes the mobile navigation menu.
	useEffect( () => {
		if ( ! menuOpen ) {
			return undefined;
		}
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setMenuOpen( false );
			}
		};
		document.addEventListener( 'keydown', onKeyDown );
		return () => document.removeEventListener( 'keydown', onKeyDown );
	}, [ menuOpen ] );

	// Logged out: login prompt whose redirect_to is the current URL including the
	// hash route, so login returns the visitor to the exact screen they wanted.
	if ( ! boot.user || boot.user.id === 0 ) {
		const sep = boot.loginUrl.indexOf( '?' ) !== -1 ? '&' : '?';
		const loginHref =
			boot.loginUrl +
			sep +
			'redirect_to=' +
			encodeURIComponent( window.location.href );

		return (
			<div className="ppq-shell-app">
				<LoggedOut loginUrl={ loginHref } />
			</div>
		);
	}

	// No permitted screens.
	if ( manifest.length === 0 ) {
		return (
			<div className="ppq-shell-app">
				<ZeroScreens />
			</div>
		);
	}

	const screenProps: ScreenProps = {
		user: boot.user,
		restNonce: boot.restNonce,
		navigate,
		route,
	};

	return (
		<div className="ppq-shell-app">
			<div
				className="screen-reader-text"
				role="status"
				aria-live="polite"
			>
				{ announce }
			</div>

			<header className="ppq-shell-topbar">
				<button
					type="button"
					className="ppq-shell-menu-toggle"
					aria-expanded={ menuOpen }
					aria-controls="ppq-shell-nav"
					onClick={ () => setMenuOpen( ( open ) => ! open ) }
				>
					<Icon name="menu" />
					<span className="screen-reader-text">
						{ __( 'Toggle navigation', 'pressprimer-quiz' ) }
					</span>
				</button>
				<span className="ppq-shell-topbar-title">
					{ boot.branding.logoUrl ? (
						<img
							className="ppq-shell-topbar-logo"
							src={ boot.branding.logoUrl }
							alt={ boot.branding.productName }
						/>
					) : (
						boot.branding.productName || activeLabel
					) }
				</span>
			</header>

			<div
				className={
					'ppq-shell-body' +
					( navCollapsed ? ' is-nav-collapsed' : '' )
				}
			>
				<Sidebar
					screens={ manifest }
					groups={ boot.groups || {} }
					branding={ boot.branding }
					activeId={ activeId }
					open={ menuOpen }
					collapsed={ navCollapsed }
					onNavigate={ ( id ) => navigate( id ) }
					onToggleCollapsed={ () => {
						writeNavCollapsed( ! navCollapsed );
						setNavCollapsed( ! navCollapsed );
					} }
				/>

				<main className="ppq-shell-main">
					{ /* Home is the hub; its greeting reads as the heading, so the
					     "Home" title is kept for screen readers but hidden visually. */ }
					<h1
						className={
							'ppq-shell-screen-title' +
							( 'home' === activeId ? ' screen-reader-text' : '' )
						}
						tabIndex={ -1 }
						ref={ headingRef }
					>
						{ activeLabel }
					</h1>
					<ScreenHost
						activeId={ activeId }
						manifest={ manifest }
						screenProps={ screenProps }
					/>
				</main>
			</div>
		</div>
	);
}
