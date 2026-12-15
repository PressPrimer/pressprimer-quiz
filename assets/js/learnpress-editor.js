/**
 * LearnPress lesson settings: the quiz picker
 *
 * Browse or search quizzes, choose one, or remove it, in the PressPrimer
 * Quiz section of LearnPress's lesson settings. Settings come from
 * window.pressPrimerQuizLearnPressMetaBox (nonce, strings).
 *
 * @package PressPrimer_Quiz
 * @since 2.0.0
 * @since 3.2.0 Moved out of an inline script tag.
 */

jQuery( function ( $ ) {
	const config = window.pressPrimerQuizLearnPressMetaBox || {};
	const strings = config.strings || {};
	const $search = $( '#ppq_quiz_search' );
	const $results = $( '#ppq_quiz_results' );
	const $quizId = $( '#ppq_quiz_id' );
	let $removeBtn = $( '.ppq-remove-quiz' );
	let searchTimeout;

	if ( ! $search.length ) {
		return;
	}

	const escapeHtml = ( text ) => $( '<div/>' ).text( text ).html();

	const formatQuiz = ( quiz ) =>
		'<div class="ppq-quiz-result-item" data-id="' +
		quiz.id +
		'" data-title="' +
		escapeHtml( quiz.title ) +
		'"><span class="ppq-quiz-id">' +
		quiz.id +
		'</span> - ' +
		escapeHtml( quiz.title ) +
		'</div>';

	const showQuizzes = ( response ) => {
		if ( response.success && response.data.quizzes.length > 0 ) {
			$results
				.html( response.data.quizzes.map( formatQuiz ).join( '' ) )
				.show();
		} else {
			$results
				.html(
					'<div class="ppq-no-results">' +
						escapeHtml( strings.noQuizzesFound || '' ) +
						'</div>'
				)
				.show();
		}
	};

	// The most recent quizzes when the field opens (unless one is chosen).
	$search.on( 'focus', function () {
		if ( $quizId.val() ) {
			return;
		}

		$.post(
			ajaxurl,
			{
				action: 'pressprimer_quiz_search_quizzes_learnpress',
				nonce: config.nonce,
				recent: 1,
			},
			showQuizzes
		);
	} );

	$search.on( 'input', function () {
		const query = $( this ).val();

		clearTimeout( searchTimeout );

		if ( query.length < 2 ) {
			$search.trigger( 'focus' );
			return;
		}

		searchTimeout = setTimeout( function () {
			$.post(
				ajaxurl,
				{
					action: 'pressprimer_quiz_search_quizzes_learnpress',
					nonce: config.nonce,
					search: query,
				},
				showQuizzes
			);
		}, 300 );
	} );

	$results.on( 'click', '.ppq-quiz-result-item', function () {
		const $item = $( this );

		$quizId.val( $item.data( 'id' ) );
		$search
			.val( $item.data( 'id' ) + ' - ' + $item.data( 'title' ) )
			.attr( 'readonly', true );
		$results.hide();

		if ( ! $removeBtn.length ) {
			const label = escapeHtml( strings.removeQuiz || '' );
			$search
				.parent()
				.append(
					'<button type="button" class="ppq-remove-quiz button-link" aria-label="' +
						label +
						'" title="' +
						label +
						'"><span class="dashicons dashicons-no-alt"></span></button>'
				);
			$removeBtn = $( '.ppq-remove-quiz' );
		}
	} );

	$( document ).on( 'click', '.ppq-remove-quiz', function () {
		$quizId.val( '' );
		$search.val( '' ).removeAttr( 'readonly' );
		$( this ).remove();
		$removeBtn = $();
	} );

	$( document ).on( 'click', function ( e ) {
		if ( ! $( e.target ).closest( '.ppq-quiz-selector' ).length ) {
			$results.hide();
		}
	} );
} );
