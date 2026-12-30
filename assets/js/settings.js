( function ( wp ) {
	'use strict';

	const { __, sprintf } = wp.i18n;
	const root = document.querySelector( '.docklingua' );

	if ( ! root ) {
		return;
	}

	const find = ( name, parent = root ) =>
		parent.querySelector( `[data-docklingua="${ name }"]` );

	const post = ( path, data = {} ) =>
		wp.apiFetch( { path: `/docklingua/v1${ path }`, method: 'POST', data } );

	const onClick = ( name, callback, parent = root ) =>
		parent
			.querySelectorAll( `[data-docklingua="${ name }"]` )
			.forEach( ( button ) =>
				button.addEventListener( 'click', () => callback( button ) )
			);

	/**
	 * Keeps a button focusable while its request is running, so screen readers do not lose their place.
	 *
	 * @param {HTMLElement}           button
	 * @param {function(): Promise<*>} action
	 */
	async function whileBusy( button, action ) {
		if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
			return;
		}

		button.setAttribute( 'aria-disabled', 'true' );

		try {
			await action();
		} finally {
			button.removeAttribute( 'aria-disabled' );
		}
	}

	function setUpMigration( screen ) {
		const dialog = find( 'dialog', screen );
		const progress = find( 'progress', screen );
		const bar = progress.querySelector( 'progress' );
		const text = find( 'progress-text', screen );
		const error = find( 'error', screen );
		const offer = screen.querySelector( '.docklingua-hero' );
		const MAX_FAILURES = 3;
		const RETRY_DELAY = 2000;

		let announcedStep = null;

		const label = ( id ) =>
			screen.querySelector( `[data-step="${ id }"] th` ).firstChild.textContent;

		function showProgress() {
			dialog.close();
			error.hidden = true;
			offer.hidden = true;
			progress.hidden = false;
			progress.querySelector( 'h2' ).focus();
		}

		function showError( message ) {
			progress.hidden = true;
			offer.hidden = false;
			error.hidden = false;
			error.textContent = message;
		}

		function updateProgress( state ) {
			const total = state.steps.reduce( ( sum, step ) => sum + step.total, 0 );
			const processed = state.steps.reduce( ( sum, step ) => sum + step.processed, 0 );
			const percent = total === 0 ? 100 : Math.round( ( processed / total ) * 100 );
			const current = state.steps[ state.position ];

			bar.value = percent;

			state.steps.forEach( ( step, index ) => {
				const cell = find( 'status', screen.querySelector( `[data-step="${ step.id }"]` ) );
				const isDone = index < state.position;

				cell.classList.toggle( 'is-done', isDone );

				if ( isDone ) {
					cell.textContent = __( 'Copied', 'docklingua' );
				} else if ( index === state.position ) {
					cell.textContent = __( 'Copying…', 'docklingua' );
				} else {
					cell.textContent = __( 'Waiting', 'docklingua' );
				}
			} );

			text.textContent = current
				? sprintf(
						/* translators: 1: percentage, 2: kind of data. */
						__( '%1$d%% · %2$s', 'docklingua' ),
						percent,
						label( current.id )
				  )
				: __( 'Checking the data and switching the plugins off…', 'docklingua' );

			if ( current && current.id !== announcedStep ) {
				announcedStep = current.id;
				wp.a11y.speak( text.textContent );
			}
		}

		/**
		 * The migration changes which tabs exist, so the address has to name this one.
		 */
		function showResult() {
			window.location.search = '?page=docklingua&tab=migration';
		}

		async function advance() {
			let failures = 0;

			for ( ;; ) {
				try {
					const state = await post( '/migration/advance' );
					failures = 0;
					updateProgress( state );

					if ( state.status === 'failed' ) {
						showError( state.error );
						return;
					}

					if ( state.status !== 'running' ) {
						showResult();
						return;
					}
				} catch ( reason ) {
					failures++;

					if ( failures >= MAX_FAILURES ) {
						showError( reason.message );
						return;
					}

					await new Promise( ( resolve ) => setTimeout( resolve, RETRY_DELAY ) );
				}
			}
		}

		onClick( 'open', () => dialog.showModal(), screen );

		onClick(
			'start',
			( button ) =>
				whileBusy( button, async () => {
					try {
						const state = await post( '/migration', { source: screen.dataset.source } );
						showProgress();
						updateProgress( state );
					} catch ( reason ) {
						dialog.close();
						showError( reason.message );
						return;
					}

					await advance();
				} ),
			screen
		);

		onClick(
			'resume',
			( button ) =>
				whileBusy( button, async () => {
					showProgress();
					await advance();
				} ),
			screen
		);

		onClick(
			'rollback',
			( button ) =>
				whileBusy( button, async () => {
					try {
						await post( '/migration/rollback' );
						showResult();
					} catch ( reason ) {
						dialog.close();
						showError( reason.message );
					}
				} ),
			screen
		);
	}

	function setUpStrings( table ) {
		onClick(
			'save-string',
			( button ) => {
				const row = button.closest( 'tr' );
				const field = row.querySelector( 'textarea' );
				const status = row.querySelector( '[role="status"]' );

				return whileBusy( button, async () => {
					status.textContent = __( 'Saving…', 'docklingua' );

					try {
						const saved = await post( `/strings/${ row.dataset.string }`, {
							language: table.dataset.language,
							value: field.value,
						} );
						field.value = saved.value;
						status.textContent = __( 'Saved', 'docklingua' );
					} catch ( reason ) {
						status.textContent = reason.message;
					}
				} );
			},
			table
		);
	}

	function setUpScanner( button ) {
		const result = find( 'scan-result' );

		button.addEventListener( 'click', () =>
			whileBusy( button, async () => {
				result.textContent = __( 'Looking for texts…', 'docklingua' );

				try {
					const { added } = await post( '/strings/scan', {
						target: document.getElementById( 'docklingua-target' ).value,
					} );
					result.textContent = sprintf(
						/* translators: %d: number of texts. */
						__( 'New texts found: %d. Filter by “Without a translation” to see them.', 'docklingua' ),
						added
					);
				} catch ( reason ) {
					result.textContent = reason.message;
				}
			} )
		);
	}

	const migration = root.querySelector( '.docklingua-migration' );
	const strings = root.querySelector( '.docklingua-strings' );
	const scan = find( 'scan' );

	if ( migration ) {
		setUpMigration( migration );
	}

	if ( strings ) {
		setUpStrings( strings );
	}

	if ( scan ) {
		setUpScanner( scan );
	}
} )( window.wp );
