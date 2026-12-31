/* Built by bin/build from assets/src/list.js and assets/src/calculator.js. Do not edit. */
( function () {
'use strict';
/*
 * Draws the answer of POST /preview or POST /calculate (SPEC §8 F4, "What the shopper sees").
 * Built into assets/editor.js and assets/calculator.js by bin/build; it has no global of its own.
 * Every field is set as text, except the three that are WooCommerce's wc_price() markup from our own server.
 * @param tag
 * @param text
 * @param className
 */
function perfqtyEl( tag, text, className ) {
	const node = document.createElement( tag );
	if ( text ) {
		node.textContent = text;
	}
	if ( className ) {
		node.className = className;
	}
	return node;
}

// The heading goes in data-label, which calculator.css shows before the value below 600 px, where the thead is hidden.
// A cell with no value gets none, so no heading stands alone.
function perfqtyCell( row, label, html, text ) {
	const cell = document.createElement( 'td' );
	if ( label && ( html || text ) ) {
		cell.dataset.label = label;
	}
	if ( html ) {
		cell.innerHTML = html;
	} else if ( text ) {
		cell.textContent = text;
	}
	row.appendChild( cell );
	return cell;
}

function perfqtyItem( row ) {
	const cell = document.createElement( 'td' );
	let label = perfqtyEl( 'span', row.label );
	if ( row.url ) {
		label = perfqtyEl( 'a', row.label );
		label.href = row.url;
	}
	cell.appendChild( label );
	if ( row.explain ) {
		cell.appendChild( perfqtyEl( 'p', row.explain, 'perfqty-explain' ) );
	}
	cell.appendChild( perfqtyEl( 'p', row.working, 'perfqty-working' ) );
	return cell;
}

// A row with a saving shows the struck regular total, then the total (F9); a row without one is as in v0.1.
function perfqtyTotalCell( tr, row, labels ) {
	if ( ! row.regular_total_html ) {
		perfqtyCell( tr, labels.total, row.total_html );
		return;
	}
	const cell = perfqtyCell( tr, labels.total, row.total_html );
	const del = perfqtyEl( 'del' );
	del.appendChild(
		perfqtyEl( 'span', labels.regularTotal + ' ', 'screen-reader-text' )
	);
	del.appendChild( perfqtyEl( 'span' ) ).innerHTML = row.regular_total_html;
	cell.insertBefore( del, cell.firstChild );
	cell.insertBefore( document.createTextNode( ' ' ), del.nextSibling );
}

function perfqtyTable( rows, labels ) {
	const table = perfqtyEl( 'table', '', 'perfqty-list' );
	const head = table.createTHead().insertRow();
	[ labels.item, labels.quantity, labels.price, labels.total ].forEach(
		( text ) => {
			head.appendChild( perfqtyEl( 'th', text ) ).scope = 'col';
		}
	);
	const body = table.createTBody();
	rows.forEach( ( row ) => {
		const tr = body.insertRow();
		tr.appendChild( perfqtyItem( row ) );
		perfqtyCell( tr, labels.quantity, '', String( row.quantity ) );
		if ( row.state === 'ok' ) {
			perfqtyCell( tr, labels.price, row.price_html );
			perfqtyTotalCell( tr, row, labels );
		} else {
			perfqtyCell( tr, labels.price, '', row.state_text );
			perfqtyCell( tr, labels.total, '', '' );
		}
	} );
	return table;
}

// The line numbers of the ticked samples in a drawn list (F12).
// eslint-disable-next-line no-unused-vars -- used by the script it is built into.
function perfqtyTicked( region ) {
	return Array.from(
		region.querySelectorAll( 'input[data-perfqty-sample]:checked' )
	).map( ( box ) => Number( box.dataset.perfqtySample ) );
}

// Under the table, one check box per sample; a sample that is not ok is disabled with its state text beside it (F12).
function perfqtySamples( samples, labels, onTick ) {
	const group = perfqtyEl( 'fieldset', '', 'perfqty-samples' );
	group.appendChild( perfqtyEl( 'legend', labels.samples ) );
	samples.forEach( ( sample ) => {
		const ok = sample.state === 'ok';
		const label = perfqtyEl( 'label', '', 'perfqty-sample' );
		const box = document.createElement( 'input' );
		box.type = 'checkbox';
		box.dataset.perfqtySample = String( sample.line );
		box.checked = ok && !! sample.selected;
		box.disabled = ! ok;
		box.addEventListener( 'change', onTick );
		label.appendChild( box );
		label.appendChild(
			document.createTextNode(
				' ' + labels.addSample.replace( '%s', sample.label ) + ' '
			)
		);
		if ( ok ) {
			label.appendChild( perfqtyEl( 'span' ) ).innerHTML =
				sample.price_html || '';
		} else {
			label.appendChild(
				perfqtyEl( 'span', sample.state_text, 'perfqty-state' )
			);
		}
		group.appendChild( label );
	} );
	return group;
}

// eslint-disable-next-line no-unused-vars -- used by the script it is built into.
function drawList( region, answer, labels, onTick ) {
	region.textContent = '';
	const rows = Array.isArray( answer.rows ) ? answer.rows : [];
	if ( rows.length ) {
		region.appendChild( perfqtyTable( rows, labels ) );
		if ( Array.isArray( answer.samples ) && answer.samples.length ) {
			region.appendChild(
				perfqtySamples( answer.samples, labels, onTick )
			);
		}
		const total = perfqtyEl( 'p', '', 'perfqty-total' );
		total.appendChild( document.createTextNode( labels.estimated + ' ' ) );
		total.appendChild( perfqtyEl( 'span' ) ).innerHTML =
			answer.total_html || '';
		total.appendChild( document.createTextNode( '. ' + labels.delivery ) );
		region.appendChild( total );
		if ( answer.saving_html && labels.save ) {
			const parts = labels.save.split( '%s' );
			const save = perfqtyEl( 'p', '', 'perfqty-saving' );
			save.appendChild( document.createTextNode( parts[ 0 ] ) );
			save.appendChild( perfqtyEl( 'span' ) ).innerHTML =
				answer.saving_html;
			save.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
			region.appendChild( save );
		}
	} else {
		region.appendChild( perfqtyEl( 'p', labels.nothing ) );
	}
	region.appendChild( perfqtyEl( 'p', answer.note, 'perfqty-note' ) );
}
/* global perfqtyLabels, drawList, perfqtyEl, perfqtyTicked */
/*
 * The front-end calculator (SPEC §8 F3 and F4): sets up each form on the page, asks POST /calculate
 * for the list and shows every state of F4's table. Nothing is sent on page load or before the shopper types.
 */
const PERFQTY_DELAY = 400;

function perfqtyListLabels( labels ) {
	const parts = labels.estimated.split( '%s' );
	return {
		item: labels.item,
		quantity: labels.quantity,
		price: labels.price,
		total: labels.total,
		nothing: labels.nothing,
		regularTotal: labels.regularTotal,
		save: labels.save,
		samples: labels.samples,
		addSample: labels.addSample,
		estimated: parts[ 0 ].trim(),
		delivery: ( parts[ 1 ] || '' ).replace( /^\.\s*/, '' ),
	};
}

function perfqtyPrepareField( input ) {
	if ( input.tagName === 'SELECT' || input.type !== 'number' ) {
		return;
	}
	const unit = input
		.closest( '.perfqty-field' )
		.querySelector( '[data-perfqty-unit]' );
	// Another unit drops the hints: they are in the input's own unit (F11).
	if ( unit && unit.value !== '0' ) {
		input.removeAttribute( 'min' );
		input.removeAttribute( 'max' );
		input.step = 'any';
		return;
	}
	input.min = input.dataset.min;
	input.max = input.dataset.max;
	input.step = input.dataset.whole === '1' ? '1' : 'any';
}

function perfqtyUnitSelect( input, id, labels ) {
	const select = document.createElement( 'select' );
	select.className = 'perfqty-unit-select';
	select.id = id + '-unit';
	select.dataset.perfqtyUnit = input.key;
	select.setAttribute(
		'aria-label',
		labels.unitFor.replace( '%s', input.label )
	);
	[ input.unit ].concat( input.units ).forEach( ( name, i ) => {
		const option = document.createElement( 'option' );
		option.value = String( i );
		option.textContent = name;
		select.appendChild( option );
	} );
	return select;
}

function perfqtySelect( input, labels ) {
	const select = document.createElement( 'select' );
	const options = input.options.map( ( o ) => [ o.key, o.label ] );
	if ( ! input.default ) {
		options.unshift( [ '', labels.choose ] );
	}
	options.forEach( ( [ key, text ] ) => {
		const option = document.createElement( 'option' );
		option.value = key;
		option.textContent = text;
		select.appendChild( option );
	} );
	select.value = input.default || '';
	return select;
}

function perfqtyFieldMarkup( input, prefix ) {
	const id = prefix + input.key;
	const field = document.createElement( 'div' );
	field.className = 'perfqty-field';
	const label = document.createElement( 'label' );
	label.htmlFor = id;
	label.textContent = input.label;
	const control = document.createElement( 'span' );
	control.className = 'perfqty-control';
	const choice = input.type === 'choice';
	const box = choice
		? perfqtySelect( input, perfqtyLabels )
		: document.createElement( 'input' );
	box.id = id;
	box.name = input.key;
	if ( ! choice ) {
		const feet = input.type === 'feet_inches';
		box.type = feet ? 'text' : 'number';
		box.inputMode = feet ? 'text' : 'decimal';
		if ( feet ) {
			box.autocomplete = 'off';
		}
		box.value = input.default === null ? '' : String( input.default );
		if ( ! feet ) {
			box.dataset.min = input.min;
			box.dataset.max = input.max;
			box.dataset.whole = input.whole ? '1' : '0';
		}
	}
	control.appendChild( box );
	if ( input.units && input.units.length ) {
		control.appendChild( perfqtyUnitSelect( input, id, perfqtyLabels ) );
	} else if ( input.unit ) {
		const unit = document.createElement( 'span' );
		unit.className = 'perfqty-unit';
		unit.textContent = input.unit;
		control.appendChild( unit );
	}
	field.append( label, control );
	if ( input.help ) {
		const help = document.createElement( 'small' );
		help.className = 'perfqty-help';
		help.id = id + '-help';
		help.textContent = input.help;
		box.setAttribute( 'aria-describedby', help.id );
		field.appendChild( help );
	}
	return field;
}

function perfqtyHeaders( root ) {
	const headers = { 'Content-Type': 'application/json' };
	if ( root.dataset.perfqtyNonce ) {
		headers[ 'X-WP-Nonce' ] = root.dataset.perfqtyNonce;
	}
	return headers;
}

/* Tells a mini-cart on the page that the cart changed; see assets/src/README.md for why these events. */
function perfqtyCartChanged() {
	document.body.dispatchEvent(
		new CustomEvent( 'wc-blocks_added_to_cart', {
			bubbles: true,
			detail: { preserveCartData: false },
		} )
	);
	if ( window.jQuery ) {
		window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
	}
}

function perfqtySetup( root ) {
	const labels = perfqtyLabels;
	const listLabels = perfqtyListLabels( labels );
	const form = root.querySelector( '.perfqty-form' );
	const region = root.querySelector( '.perfqty-results' );
	const add = root.querySelector( '.perfqty-add' );
	const state = {
		version: root.dataset.perfqtyVersion,
		timer: 0,
		abort: null,
		last: null,
		listed: false,
		added: null,
		ticked: [],
	};

	const unitSelects = () =>
		Array.from( form.querySelectorAll( '[data-perfqty-unit]' ) );
	const inputs = () =>
		Array.from(
			form.querySelectorAll( 'input, select:not([data-perfqty-unit])' )
		);
	// The "Added to your cart" box outlives the list: only the next /cart answer replaces it.
	const emptyRegion = () => {
		region.textContent = '';
		if ( state.added ) {
			region.appendChild( state.added );
		}
	};
	const message = ( text, buttonLabel, onClick ) => {
		emptyRegion();
		region.classList.remove( 'perfqty-stale' );
		region.removeAttribute( 'aria-busy' );
		const p = document.createElement( 'p' );
		p.className = 'perfqty-status';
		p.textContent = text;
		region.appendChild( p );
		if ( buttonLabel ) {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.textContent = buttonLabel;
			button.addEventListener( 'click', onClick );
			region.appendChild( button );
		}
		state.listed = false;
		add.disabled = true;
	};
	const clearErrors = () => {
		form.querySelectorAll( '.perfqty-error' ).forEach( ( e ) => {
			e.remove();
		} );
		inputs().forEach( ( i ) => {
			i.removeAttribute( 'aria-invalid' );
			const ids = ( i.getAttribute( 'aria-describedby' ) || '' )
				.split( ' ' )
				.filter( ( s ) => s && ! s.endsWith( '-error' ) );
			if ( ids.length ) {
				i.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				i.removeAttribute( 'aria-describedby' );
			}
		} );
	};
	const showErrors = ( errors ) => {
		message( '' );
		// Only the region's own status line: the added box's heading is also a .perfqty-status, inside the box.
		region
			.querySelectorAll( ':scope > .perfqty-status' )
			.forEach( ( e ) => {
				e.remove();
			} );
		inputs().forEach( ( i ) => {
			if ( ! errors[ i.name ] ) {
				return;
			}
			const span = document.createElement( 'span' );
			span.className = 'perfqty-error';
			span.id = i.id + '-error';
			span.textContent = errors[ i.name ];
			i.closest( '.perfqty-field' ).appendChild( span );
			i.setAttribute( 'aria-invalid', 'true' );
			const described = i.getAttribute( 'aria-describedby' ) || '';
			i.setAttribute(
				'aria-describedby',
				( described + ' ' + span.id ).trim()
			);
		} );
	};
	const redraw = ( data ) => {
		const typed = {};
		inputs().forEach( ( i ) => ( typed[ i.name ] = i.value ) );
		const chosen = {};
		unitSelects().forEach( ( u ) => {
			chosen[ u.dataset.perfqtyUnit ] =
				u.selectedOptions[ 0 ].textContent;
		} );
		const first = inputs()[ 0 ];
		const found = first ? first.id.match( /^perfqty-\d+-/ ) : null;
		const prefix = found ? found[ 0 ] : 'perfqty-0-';
		form.querySelectorAll( '.perfqty-field' ).forEach( ( f ) => {
			f.remove();
		} );
		const actions = form.querySelector( '.perfqty-actions' );
		data.form.inputs.forEach( ( input ) => {
			const field = perfqtyFieldMarkup( input, prefix );
			const box = field.querySelector( 'input, select' );
			const kept = typed[ input.key ];
			// A chosen option stays chosen only while its key still exists.
			if (
				kept !== undefined &&
				( ! input.options ||
					input.options.some( ( o ) => o.key === kept ) )
			) {
				box.value = kept;
			}
			const unit = field.querySelector( '[data-perfqty-unit]' );
			if ( unit ) {
				// A chosen unit stays chosen only while its name still exists.
				Array.from( unit.options ).forEach( ( o ) => {
					if ( o.textContent === chosen[ input.key ] ) {
						unit.value = o.value;
					}
				} );
			}
			perfqtyPrepareField( box );
			form.insertBefore( field, actions );
		} );
		state.version = data.form.version;
		save();
	};
	const show = ( answer ) => {
		region.removeAttribute( 'aria-busy' );
		region.classList.remove( 'perfqty-stale' );
		drawList( region, answer, listLabels, onTick );
		if ( state.added ) {
			region.insertBefore( state.added, region.firstChild );
		}
		state.listed = true;
		state.ticked = perfqtyTicked( region );
		const rows = Array.isArray( answer.rows ) ? answer.rows : [];
		// The button counts the rows and the ticked samples that can be added (F12).
		const extra = answer.addable_samples || 0;
		const n = ( answer.addable || 0 ) + extra;
		const all = rows.length + extra;
		add.disabled = n < 1;
		add.textContent = labels.addToCart;
		if ( n > 0 ) {
			const text = n === all ? labels.addAll : labels.addSome;
			add.textContent = text.replace( '%1$s', n ).replace( '%2$s', all );
		}
	};
	const retry = () => send( state.last );
	const reload = () => window.location.reload();
	const failure = ( res, data ) => {
		const code = data && data.code;
		const fresh = data && data.data && data.data.form;
		if ( res.status === 400 && code === 'perfqty_bad_input' ) {
			showErrors( ( data.data && data.data.errors ) || {} );
		} else if ( res.status === 404 ) {
			message( labels.gone );
		} else if ( res.status === 409 && fresh ) {
			redraw( data.data );
			message( labels.changed );
		} else if ( res.status === 422 ) {
			message( labels.failed );
		} else if (
			res.status === 403 &&
			code === 'rest_cookie_invalid_nonce'
		) {
			message( labels.expired, labels.reload, reload );
		} else {
			message( labels.unreachable, labels.retry, retry );
		}
	};
	const line = ( item, reason ) => {
		const li = document.createElement( 'li' );
		li.textContent =
			item.quantity +
			' \u00d7 ' +
			item.label +
			( reason ? ': ' + item.reason : '' );
		return li;
	};
	const group = ( box, heading, items, reason ) => {
		if ( ! items.length ) {
			return;
		}
		box.appendChild( perfqtyEl( 'p', heading, 'perfqty-status' ) );
		const ul = perfqtyEl( 'ul', '', 'perfqty-lines' );
		items.forEach( ( item ) => ul.appendChild( line( item, reason ) ) );
		box.appendChild( ul );
	};
	const showAdded = ( answer ) => {
		const added = Array.isArray( answer.added ) ? answer.added : [];
		const not = Array.isArray( answer.not_added ) ? answer.not_added : [];
		const box = perfqtyEl( 'div', '', 'perfqty-added' );
		group( box, labels.added, added, false );
		group( box, labels.notAdded, not, true );
		if ( answer.cart_url ) {
			const link = perfqtyEl( 'a', labels.viewCart );
			link.href = answer.cart_url;
			box.appendChild( link );
		}
		setAdded( box );
		if ( added.length ) {
			perfqtyCartChanged();
		}
	};
	const setAdded = ( box ) => {
		clearAdded();
		state.added = box;
		region.insertBefore( box, region.firstChild );
	};
	const clearAdded = () => {
		if ( state.added ) {
			state.added.remove();
		}
		state.added = null;
	};
	// Never aborted: the server has already changed the cart, so its answer is always shown.
	const addToCart = () => {
		if ( ! state.last || add.disabled ) {
			return;
		}
		const body = state.last;
		// The /calculate this press came from. Only a failure is dropped when a newer one has started.
		const calc = state.abort;
		add.disabled = true;
		fetch( root.dataset.perfqtyRest + 'cart', {
			method: 'POST',
			credentials: 'same-origin',
			headers: perfqtyHeaders( root ),
			body: JSON.stringify( body ),
		} )
			.then( ( res ) =>
				res
					.json()
					.catch( () => ( {} ) )
					.then( ( data ) => {
						if ( res.ok ) {
							showAdded( data );
						} else if (
							res.status === 409 &&
							data.code === 'perfqty_nothing_to_add'
						) {
							const box = perfqtyEl( 'div', '', 'perfqty-added' );
							box.appendChild(
								perfqtyEl( 'p', labels.nothingToAdd )
							);
							setAdded( box );
						} else if ( state.abort === calc ) {
							failure( res, data );
							return;
						}
						add.disabled = ! state.listed || isStale();
					} )
			)
			.catch( () => {
				if ( state.abort === calc ) {
					message( labels.unreachable, labels.retry, () =>
						send( state.last )
					);
				} else {
					add.disabled = ! state.listed || isStale();
				}
			} );
	};
	const isStale = () => region.classList.contains( 'perfqty-stale' );
	const send = ( body ) => {
		clearTimeout( state.timer );
		if ( state.abort ) {
			state.abort.abort();
		}
		const abort = new AbortController();
		state.abort = abort;
		state.last = body;
		clearErrors();
		message( labels.working );
		region.setAttribute( 'aria-busy', 'true' );
		fetch( root.dataset.perfqtyRest + 'calculate', {
			method: 'POST',
			credentials: 'same-origin',
			headers: perfqtyHeaders( root ),
			body: JSON.stringify( body ),
			signal: abort.signal,
		} )
			.then( ( res ) =>
				res
					.json()
					.catch( () => ( {} ) )
					.then( ( data ) => {
						if ( state.abort !== abort ) {
							return;
						}
						if ( res.ok ) {
							show( data );
						} else {
							failure( res, data );
						}
					} )
			)
			.catch( () => {
				if ( state.abort === abort ) {
					message( labels.unreachable, labels.retry, retry );
				}
			} );
	};
	const request = () => {
		const values = {};
		inputs().forEach( ( i ) => ( values[ i.name ] = i.value ) );
		const body = {
			calculator: Number( root.dataset.perfqtyCalculator ),
			version: state.version,
			inputs: values,
		};
		const units = {};
		unitSelects().forEach( ( u ) => {
			units[ u.dataset.perfqtyUnit ] = Number( u.value );
		} );
		if ( unitSelects().length ) {
			body.units = units;
		}
		if ( state.ticked.length ) {
			body.samples = state.ticked;
		}
		return body;
	};
	const complete = () => inputs().every( ( i ) => i.value !== '' );
	// A tick is a change to a field: the list is asked for again after the delay (F4, F12).
	const onTick = () => {
		state.ticked = perfqtyTicked( region );
		clearTimeout( state.timer );
		region.classList.add( 'perfqty-stale' );
		add.disabled = true;
		state.timer = setTimeout( () => send( request() ), PERFQTY_DELAY );
	};

	// F13: the typed text stays in this tab's sessionStorage and nowhere else. Any failure is ignored.
	const storeKey = 'perfqty-' + root.dataset.perfqtyCalculator;
	const save = () => {
		const typed = {};
		inputs().forEach( ( i ) => ( typed[ i.name ] = i.value ) );
		const units = {};
		unitSelects().forEach( ( u ) => {
			units[ u.dataset.perfqtyUnit ] = u.selectedOptions[ 0 ].textContent;
		} );
		try {
			window.sessionStorage.setItem(
				storeKey,
				JSON.stringify( { inputs: typed, units } )
			);
		} catch {
			// Blocked, private mode or full: the calculator works as without it.
		}
	};
	// Fills the fields from the stored entry; true when there was one to use.
	const restore = () => {
		let kept;
		try {
			kept = JSON.parse( window.sessionStorage.getItem( storeKey ) );
		} catch {
			return false;
		}
		if ( ! kept || typeof kept !== 'object' || Array.isArray( kept ) ) {
			return false;
		}
		const typed =
			kept.inputs && typeof kept.inputs === 'object' ? kept.inputs : {};
		const units =
			kept.units && typeof kept.units === 'object' ? kept.units : {};
		unitSelects().forEach( ( u ) => {
			Array.from( u.options ).forEach( ( o ) => {
				if ( o.textContent === units[ u.dataset.perfqtyUnit ] ) {
					u.value = o.value;
				}
			} );
		} );
		inputs().forEach( ( i ) => {
			const text = typed[ i.name ];
			if ( typeof text !== 'string' ) {
				return;
			}
			// A chosen option stays chosen only while its key still exists.
			if (
				i.tagName === 'SELECT' &&
				! Array.from( i.options ).some( ( o ) => o.value === text )
			) {
				return;
			}
			i.value = text;
		} );
		return true;
	};

	const restored = restore();
	inputs().forEach( perfqtyPrepareField );
	add.addEventListener( 'click', addToCart );
	form.addEventListener( 'input', ( event ) => {
		save();
		if ( event.target.dataset.perfqtyUnit ) {
			const box = form.elements[ event.target.dataset.perfqtyUnit ];
			perfqtyPrepareField( box );
		}
		clearTimeout( state.timer );
		if ( state.listed ) {
			region.classList.add( 'perfqty-stale' );
			add.disabled = true;
		}
		if ( complete() ) {
			state.timer = setTimeout( () => {
				if ( complete() ) {
					send( request() );
				}
			}, PERFQTY_DELAY );
		}
	} );
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		if ( complete() ) {
			send( request() );
		}
	} );
	// One request, with no delay, as if the values had just been typed.
	if ( restored && complete() ) {
		send( request() );
	}
}

document.querySelectorAll( '.perfqty' ).forEach( perfqtySetup );
} )();
