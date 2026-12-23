/* global perfqtyLabels, drawList */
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
		estimated: parts[ 0 ].trim(),
		delivery: ( parts[ 1 ] || '' ).replace( /^\.\s*/, '' ),
	};
}

function perfqtyPrepareField( input ) {
	input.min = input.dataset.min;
	input.max = input.dataset.max;
	input.step = input.dataset.whole === '1' ? '1' : 'any';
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
	const box = document.createElement( 'input' );
	box.type = 'number';
	box.inputMode = 'decimal';
	box.id = id;
	box.name = input.key;
	box.value = input.default === null ? '' : String( input.default );
	box.dataset.min = input.min;
	box.dataset.max = input.max;
	box.dataset.whole = input.whole ? '1' : '0';
	control.appendChild( box );
	if ( input.unit ) {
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
	};

	const inputs = () => Array.from( form.querySelectorAll( 'input' ) );
	const message = ( text, buttonLabel, onClick ) => {
		region.textContent = '';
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
		region.textContent = '';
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
		const first = inputs()[ 0 ];
		const found = first ? first.id.match( /^perfqty-\d+-/ ) : null;
		const prefix = found ? found[ 0 ] : 'perfqty-0-';
		form.querySelectorAll( '.perfqty-field' ).forEach( ( f ) => {
			f.remove();
		} );
		const actions = form.querySelector( '.perfqty-actions' );
		data.form.inputs.forEach( ( input ) => {
			const field = perfqtyFieldMarkup( input, prefix );
			const box = field.querySelector( 'input' );
			if ( typed[ input.key ] !== undefined ) {
				box.value = typed[ input.key ];
			}
			perfqtyPrepareField( box );
			form.insertBefore( field, actions );
		} );
		state.version = data.form.version;
	};
	const show = ( answer ) => {
		region.removeAttribute( 'aria-busy' );
		region.classList.remove( 'perfqty-stale' );
		drawList( region, answer, listLabels );
		state.listed = true;
		const rows = Array.isArray( answer.rows ) ? answer.rows : [];
		const n = answer.addable || 0;
		add.disabled = n < 1;
		add.textContent = labels.addToCart;
		if ( n > 0 ) {
			const text = n === rows.length ? labels.addAll : labels.addSome;
			add.textContent = text
				.replace( '%1$s', n )
				.replace( '%2$s', rows.length );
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
		const headers = { 'Content-Type': 'application/json' };
		if ( root.dataset.perfqtyNonce ) {
			headers[ 'X-WP-Nonce' ] = root.dataset.perfqtyNonce;
		}
		fetch( root.dataset.perfqtyRest + 'calculate', {
			method: 'POST',
			credentials: 'same-origin',
			headers,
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
		return {
			calculator: Number( root.dataset.perfqtyCalculator ),
			version: state.version,
			inputs: values,
		};
	};
	const complete = () => inputs().every( ( i ) => i.value !== '' );

	inputs().forEach( perfqtyPrepareField );
	form.addEventListener( 'input', () => {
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
}

document.querySelectorAll( '.perfqty' ).forEach( perfqtySetup );
