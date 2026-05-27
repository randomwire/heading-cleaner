/* global HeadingCleanerData, wp */
( function () {
	'use strict';

	const { restRoot, nonce, strings } = HeadingCleanerData;
	const apiFetch = wp.apiFetch;

	// Ensure apiFetch includes the nonce on all requests.
	apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );

	const resultsEl  = document.getElementById( 'hc-results' );
	const scanBtn    = document.getElementById( 'hc-scan-button' );
	const progressEl = document.getElementById( 'hc-scan-progress' );
	const bulkEl     = document.getElementById( 'hc-bulk-actions' );
	const selectAll  = document.getElementById( 'hc-select-all' );
	const bulkApply  = document.getElementById( 'hc-bulk-apply' );
	const bulkSkip   = document.getElementById( 'hc-bulk-skip' );

	// In-memory store: post_id -> row DOM element + diagnosis.
	const rows = new Map();

	scanBtn.addEventListener( 'click', runScan );
	selectAll.addEventListener( 'change', handleSelectAll );
	bulkApply.addEventListener( 'click', handleBulkApply );
	bulkSkip.addEventListener( 'click', handleBulkSkip );

	async function runScan() {
		scanBtn.disabled = true;
		scanBtn.textContent = strings.scanning;
		resultsEl.innerHTML = '';
		rows.clear();
		bulkEl.hidden = true;

		let page = 1;
		let total = 0;
		let scanned = 0;

		try {
			// eslint-disable-next-line no-constant-condition
			while ( true ) {
				const batch = await apiFetch( {
					url: `${ restRoot }/scan?page=${ page }&batch_size=50`,
					method: 'GET',
				} );

				total   = batch.total_found;
				scanned = Math.min( total, page * 50 );
				progressEl.textContent = strings.scanProgress
					.replace( '%1$d', scanned )
					.replace( '%2$d', total );

				for ( const row of batch.results ) {
					appendRow( row );
				}

				if ( batch.done ) {
					break;
				}
				page += 1;
			}

			if ( rows.size === 0 ) {
				const empty = document.createElement( 'div' );
				empty.className = 'hc-empty';
				empty.textContent = strings.noResults;
				resultsEl.appendChild( empty );
			} else {
				bulkEl.hidden = false;
			}
		} catch ( e ) {
			progressEl.textContent = strings.failed + ': ' + ( e.message || e );
		} finally {
			scanBtn.disabled = false;
			scanBtn.textContent = strings.scanButton;
		}
	}

	function appendRow( data ) {
		const row = document.createElement( 'div' );
		row.className = 'hc-row';
		row.dataset.postId = String( data.id );
		row.dataset.status = data.status;

		row.appendChild( renderHeader( data ) );
		row.appendChild( renderBody( data ) );

		resultsEl.appendChild( row );
		rows.set( data.id, { el: row, data } );
	}

	function renderHeader( data ) {
		const header = document.createElement( 'div' );
		header.className = 'hc-row-header';

		const checkbox = document.createElement( 'input' );
		checkbox.type = 'checkbox';
		checkbox.className = 'hc-row-check';
		checkbox.disabled = data.status !== 'needs_shift';
		checkbox.addEventListener( 'click', ( e ) => e.stopPropagation() );
		header.appendChild( checkbox );

		const title = document.createElement( 'div' );
		title.className = 'hc-row-title';
		title.textContent = data.title;
		const meta = document.createElement( 'span' );
		meta.className = 'hc-row-meta';
		meta.textContent = ` · ${ data.post_type } · ${ data.post_status } · `;
		if ( data.view_link ) {
			const idLink = document.createElement( 'a' );
			idLink.href = data.view_link;
			idLink.target = '_blank';
			idLink.rel = 'noopener';
			idLink.textContent = '#' + data.id;
			// Clicking the link should open the post, not toggle the row expansion.
			idLink.addEventListener( 'click', ( e ) => e.stopPropagation() );
			meta.appendChild( idLink );
		} else {
			meta.appendChild( document.createTextNode( '#' + data.id ) );
		}
		title.appendChild( meta );
		header.appendChild( title );

		const levels = document.createElement( 'div' );
		levels.className = 'hc-row-meta';
		levels.textContent = '{' + data.levels.map( ( l ) => 'H' + l ).join( ', ' ) + '}';
		header.appendChild( levels );

		const mapping = document.createElement( 'div' );
		mapping.className = 'hc-row-meta';
		mapping.textContent = Object.keys( data.map || {} ).length
			? Object.entries( data.map ).map( ( [ from, to ] ) => `H${ from }→H${ to }` ).join( ' · ' )
			: '—';
		header.appendChild( mapping );

		const status = document.createElement( 'span' );
		status.className = 'hc-status ' + data.status;
		status.textContent = statusLabel( data.status );
		header.appendChild( status );

		const toggle = document.createElement( 'span' );
		toggle.className = 'dashicons dashicons-arrow-down-alt2';
		header.appendChild( toggle );

		header.addEventListener( 'click', () => {
			header.parentElement.classList.toggle( 'expanded' );
		} );

		return header;
	}

	function renderBody( data ) {
		const body = document.createElement( 'div' );
		body.className = 'hc-row-body';

		const preview = document.createElement( 'div' );
		preview.className = 'hc-preview';

		const before = document.createElement( 'div' );
		before.innerHTML = `<h4>${ strings.before }</h4>`;
		before.appendChild( renderOutline( data.outline ) );

		const after = document.createElement( 'div' );
		after.innerHTML = `<h4>${ strings.after }</h4>`;
		after.appendChild( renderOutline( data.proposed ) );

		preview.appendChild( before );
		preview.appendChild( after );
		body.appendChild( preview );

		if ( data.reasons && data.reasons.length ) {
			const reasons = document.createElement( 'div' );
			reasons.className = 'hc-reasons';
			reasons.textContent = data.reasons.map( reasonLabel ).join( '; ' );
			body.appendChild( reasons );
		}

		const actions = document.createElement( 'div' );
		actions.className = 'hc-row-actions';

		if ( data.status === 'needs_shift' ) {
			const applyBtn = document.createElement( 'button' );
			applyBtn.type = 'button';
			applyBtn.className = 'button button-primary';
			applyBtn.textContent = strings.apply;
			applyBtn.addEventListener( 'click', () => applyRow( data.id ) );
			actions.appendChild( applyBtn );
		}

		// Always expose "View in editor" — auto-fixable posts may still warrant manual
		// review, and review/no-auto posts need it as their only action.
		if ( data.edit_link ) {
			const viewBtn = document.createElement( 'a' );
			viewBtn.className = 'button';
			viewBtn.href = data.edit_link;
			viewBtn.target = '_blank';
			viewBtn.rel = 'noopener';
			viewBtn.textContent = strings.viewEditor;
			actions.appendChild( viewBtn );
		}

		const skipBtn = document.createElement( 'button' );
		skipBtn.type = 'button';
		skipBtn.className = 'button';
		skipBtn.textContent = strings.skip;
		skipBtn.addEventListener( 'click', () => skipRow( data.id ) );
		actions.appendChild( skipBtn );

		body.appendChild( actions );
		return body;
	}

	function renderOutline( outline ) {
		const ul = document.createElement( 'ul' );
		ul.className = 'hc-outline';
		for ( const h of outline ) {
			const li = document.createElement( 'li' );
			li.className = 'l-indent-' + h.level;
			const badge = document.createElement( 'span' );
			badge.className = 'hc-badge l' + h.level;
			badge.textContent = 'H' + h.level;
			const text = document.createElement( 'span' );
			text.textContent = h.text || '(empty)';
			li.appendChild( badge );
			li.appendChild( text );
			ul.appendChild( li );
		}
		return ul;
	}

	function statusLabel( status ) {
		switch ( status ) {
			case 'needs_shift':     return strings.statusShift;
			case 'needs_review':    return strings.statusReview;
			case 'cannot_auto_fix': return strings.statusNoAuto;
			default:                return status;
		}
	}

	function reasonLabel( key ) {
		switch ( key ) {
			case 'contains_body_h1':              return strings.reasonH1;
			case 'hierarchy_gap':                 return strings.reasonGap;
			case 'reusable_block_headings_skipped':
			case 'reusable_block_headings_only':  return strings.reasonReuse;
			default:                              return key;
		}
	}

	async function applyRow( postId ) {
		const entry = rows.get( postId );
		if ( ! entry ) return;
		entry.el.classList.add( 'busy' );

		try {
			const res = await apiFetch( {
				url: `${ restRoot }/apply`,
				method: 'POST',
				data: { post_id: postId },
			} );
			markApplied( postId, res );
		} catch ( e ) {
			alert( strings.failed + ': ' + ( e.message || JSON.stringify( e ) ) );
		} finally {
			entry.el.classList.remove( 'busy' );
		}
	}

	function markApplied( postId, res ) {
		const entry = rows.get( postId );
		if ( ! entry ) return;
		const statusEl = entry.el.querySelector( '.hc-status' );
		statusEl.className = 'hc-status applied';
		statusEl.textContent = strings.applied;

		const actionsEl = entry.el.querySelector( '.hc-row-actions' );
		if ( actionsEl && res.revision_url ) {
			actionsEl.innerHTML = '';
			const viewRev = document.createElement( 'a' );
			viewRev.className = 'button';
			viewRev.href = res.revision_url;
			viewRev.target = '_blank';
			viewRev.rel = 'noopener';
			viewRev.textContent = strings.viewRevision;
			actionsEl.appendChild( viewRev );
		}

		const checkbox = entry.el.querySelector( '.hc-row-check' );
		if ( checkbox ) {
			checkbox.checked = false;
			checkbox.disabled = true;
		}
	}

	async function skipRow( postId ) {
		try {
			await apiFetch( {
				url: `${ restRoot }/skip`,
				method: 'POST',
				data: { post_id: postId, skip: true },
			} );
			const entry = rows.get( postId );
			if ( entry ) {
				entry.el.remove();
				rows.delete( postId );
			}
			if ( rows.size === 0 ) {
				bulkEl.hidden = true;
			}
		} catch ( e ) {
			alert( strings.failed + ': ' + ( e.message || JSON.stringify( e ) ) );
		}
	}

	function handleSelectAll( e ) {
		const checked = e.target.checked;
		for ( const { el, data } of rows.values() ) {
			if ( data.status === 'needs_shift' ) {
				const cb = el.querySelector( '.hc-row-check' );
				if ( cb ) cb.checked = checked;
			}
		}
	}

	function selectedIds() {
		const ids = [];
		for ( const [ id, { el } ] of rows.entries() ) {
			const cb = el.querySelector( '.hc-row-check' );
			if ( cb && cb.checked && ! cb.disabled ) {
				ids.push( id );
			}
		}
		return ids;
	}

	async function handleBulkApply() {
		const ids = selectedIds();
		for ( const id of ids ) {
			// Sequential: REST-triggered updates can be DB-heavy; parallelising
			// buys us little and risks lock contention on the posts table.
			// eslint-disable-next-line no-await-in-loop
			await applyRow( id );
		}
	}

	async function handleBulkSkip() {
		const ids = selectedIds();
		for ( const id of ids ) {
			// eslint-disable-next-line no-await-in-loop
			await skipRow( id );
		}
	}
} )();
