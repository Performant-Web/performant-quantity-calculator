/* Built by bin/build from assets/src/list.js and assets/src/editor.js. Do not edit. */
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

// eslint-disable-next-line no-unused-vars -- used by the script it is built into.
function drawList( region, answer, labels ) {
	region.textContent = '';
	const rows = Array.isArray( answer.rows ) ? answer.rows : [];
	if ( rows.length ) {
		region.appendChild( perfqtyTable( rows, labels ) );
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
/*
 * The calculator editor: row buttons, key suggestions and the test panel (SPEC §8 F1).
 * Built with list.js into assets/editor.js by bin/build. Settings come from perfqtyEditor.
 */
/* global drawList */
const perfqtySettings = window.perfqtyEditor;
const perfqtyReserved = [
	'ceil',
	'floor',
	'round',
	'abs',
	'sqrt',
	'min',
	'max',
	'pi',
];

function perfqtyRows( group ) {
	return Array.from(
		document.querySelectorAll(
			'[data-perfqty-rows="' + group + '"] > tbody > tr'
		)
	);
}

function perfqtyFieldName( field ) {
	const match = /\]\[([a-z_]+)\]$/.exec( field.name );
	return match ? match[ 1 ] : '';
}

function perfqtyValue( field ) {
	if ( field.type !== 'checkbox' ) {
		return field.value;
	}
	return field.checked ? '1' : '0';
}

// One row as the form holds it: field name to text.
function perfqtyRowData( row ) {
	const data = {};
	row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
		data[ perfqtyFieldName( field ) ] = perfqtyValue( field );
	} );
	return data;
}

function perfqtyIsBlank( data, blank ) {
	return Object.keys( blank ).every(
		( name ) => ( data[ name ] ?? '' ) === blank[ name ]
	);
}

/** The form in F1's shape; untouched blank rows are left out, as the save leaves them out. */
function perfqtyDefinition() {
	const definition = {
		waste: document.getElementById( 'perfqty-f-waste' )?.value ?? '',
		note: document.getElementById( 'perfqty-f-note' )?.value ?? '',
	};
	[ 'inputs', 'lines' ].forEach( ( group ) => {
		definition[ group ] = perfqtyRows( group )
			.map( perfqtyRowData )
			.filter(
				( data ) =>
					! perfqtyIsBlank( data, perfqtySettings.blank[ group ] )
			);
	} );
	return definition;
}

/* ---- Rows ---- */

function perfqtyRenumber( group ) {
	const singular = perfqtySettings.singular[ group ];
	perfqtyRows( group ).forEach( ( row, i ) => {
		row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
			field.name = field.name.replace(
				/^(perfqty\[[a-z]+\])\[\d+\]/,
				'$1[' + i + ']'
			);
			if ( field.id ) {
				const fieldName = perfqtyFieldName( field );
				const id = 'perfqty-f-' + group + '-' + i + '-' + fieldName;
				row.querySelectorAll( 'label[for="' + field.id + '"]' ).forEach(
					( label ) => ( label.htmlFor = id )
				);
				field.id = id;
			}
		} );
		row.querySelectorAll( '[data-perfqty-action]' ).forEach( ( button ) => {
			const text = perfqtySettings.labels[ button.dataset.perfqtyAction ];
			button.setAttribute(
				'aria-label',
				text
					.replace( '%1$s', singular )
					.replace( '%2$d', String( i + 1 ) )
			);
		} );
		// Not `disabled`: a disabled button would drop the focus of a row moved to an end.
		row.querySelector( '[data-perfqty-action="up"]' ).setAttribute(
			'aria-disabled',
			String( i === 0 )
		);
		row.querySelector( '[data-perfqty-action="down"]' ).setAttribute(
			'aria-disabled',
			String( i === perfqtyRows( group ).length - 1 )
		);
	} );
	const add = document.querySelector( '[data-perfqty-add="' + group + '"]' );
	add.disabled = perfqtyRows( group ).length >= perfqtySettings.caps[ group ];
}

function perfqtyButton( action, text ) {
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button';
	button.dataset.perfqtyAction = action;
	button.textContent = text;
	return button;
}

function perfqtyAddButtons( row ) {
	const cell = document.createElement( 'td' );
	[ 'up', 'down', 'remove' ].forEach( ( action ) => {
		cell.appendChild(
			perfqtyButton( action, perfqtySettings.labels[ action + 'Text' ] )
		);
		cell.appendChild( document.createTextNode( ' ' ) );
	} );
	row.appendChild( cell );
}

function perfqtyChanged( group, focus ) {
	perfqtyRenumber( group );
	if ( focus ) {
		focus.focus();
	}
	if ( group === 'inputs' ) {
		perfqtyRebuildTestFields();
	}
}

function perfqtyMove( row, group, step ) {
	const sibling =
		step < 0 ? row.previousElementSibling : row.nextElementSibling;
	if ( ! sibling ) {
		return;
	}
	const action = step < 0 ? 'up' : 'down';
	row.parentNode.insertBefore(
		row,
		step < 0 ? sibling : sibling.nextSibling
	);
	perfqtyRenumber( group );
	row.querySelector( '[data-perfqty-action="' + action + '"]' ).focus();
	if ( group === 'inputs' ) {
		perfqtyRebuildTestFields();
	}
}

function perfqtyOnRowClick( event, group ) {
	const button = event.target.closest( '[data-perfqty-action]' );
	if ( ! button ) {
		return;
	}
	const row = button.closest( 'tr' );
	const action = button.dataset.perfqtyAction;
	if ( action === 'remove' ) {
		row.remove();
		perfqtyChanged(
			group,
			document.querySelector( '[data-perfqty-add="' + group + '"]' )
		);
	} else {
		perfqtyMove( row, group, action === 'up' ? -1 : 1 );
	}
}

function perfqtyBlankRow( template, group ) {
	const row = template.cloneNode( true );
	row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
		const blank =
			perfqtySettings.blank[ group ][ perfqtyFieldName( field ) ];
		if ( field.type === 'checkbox' ) {
			field.checked = blank === '1';
		} else if ( field.tagName === 'SELECT' ) {
			field.textContent = '';
		} else if ( blank !== undefined ) {
			field.value = blank;
		}
	} );
	row.querySelectorAll(
		'.select2, .select2-container, p.description, [data-perfqty-action]'
	).forEach( ( node ) => node.remove() );
	row.querySelectorAll( '[aria-invalid]' ).forEach( ( node ) =>
		node.removeAttribute( 'aria-invalid' )
	);
	return row;
}

function perfqtySetupRows( group ) {
	const table = document.querySelector(
		'[data-perfqty-rows="' + group + '"]'
	);
	const rows = perfqtyRows( group );
	const template = rows[ rows.length - 1 ].cloneNode( true );
	table.tHead.rows[ 0 ].appendChild(
		document.createElement( 'th' )
	).innerHTML =
		'<span class="screen-reader-text">' +
		perfqtySettings.labels.actions +
		'</span>';
	rows.forEach( perfqtyAddButtons );
	const add = document.createElement( 'button' );
	add.type = 'button';
	add.className = 'button';
	add.dataset.perfqtyAdd = group;
	add.textContent = perfqtySettings.labels[ group + 'Add' ];
	const scroll = document.createElement( 'div' );
	scroll.style.overflowX = 'auto';
	table.before( scroll );
	scroll.appendChild( table );
	scroll.after( add );
	add.addEventListener( 'click', () => {
		const row = perfqtyBlankRow( template, group );
		perfqtyAddButtons( row );
		table.tBodies[ 0 ].appendChild( row );
		perfqtyRenumber( group );
		window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
		row.querySelector( 'input[type="text"], select' )?.focus();
		perfqtyRebuildTestFields();
	} );
	table.addEventListener( 'click', ( event ) =>
		perfqtyOnRowClick( event, group )
	);
	perfqtyRenumber( group );
}

/* ---- Key suggestions ---- */

function perfqtySuggest( label, taken ) {
	let key = label
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' );
	if ( /^[0-9]/.test( key ) ) {
		key = 'n_' + key;
	}
	key = key.slice( 0, 20 ).replace( /_+$/, '' );
	if ( ! key ) {
		return '';
	}
	let candidate = key;
	for (
		let n = 2;
		taken.includes( candidate ) || perfqtyReserved.includes( candidate );
		n++
	) {
		const suffix = '_' + n;
		candidate = key.slice( 0, 20 - suffix.length ) + suffix;
	}
	return candidate;
}

function perfqtyOnLabelInput( event ) {
	const field = event.target;
	const row = field.closest( 'tr' );
	if (
		! row ||
		perfqtyFieldName( field ) !== 'label' ||
		! row.closest( '[data-perfqty-rows="inputs"]' )
	) {
		return;
	}
	const keyField = row.querySelector( '[name$="[key]"]' );
	if (
		keyField.value !== '' &&
		keyField.value !== keyField.dataset.perfqtySuggested
	) {
		return;
	}
	const taken = perfqtyRows( 'inputs' )
		.filter( ( other ) => other !== row )
		.map( ( other ) => other.querySelector( '[name$="[key]"]' ).value );
	keyField.value = perfqtySuggest( field.value, taken );
	keyField.dataset.perfqtySuggested = keyField.value;
	perfqtyRebuildTestFields();
}

/* ---- The test panel ---- */

const perfqtyPanel = { typed: {}, fields: null, results: null };

function perfqtyRebuildTestFields() {
	if ( ! perfqtyPanel.fields ) {
		return;
	}
	perfqtyPanel.fields
		.querySelectorAll( 'input' )
		.forEach(
			( input ) =>
				( perfqtyPanel.typed[ input.dataset.key ] = input.value )
		);
	perfqtyPanel.fields.textContent = '';
	perfqtyRows( 'inputs' ).forEach( ( row, i ) => {
		const data = perfqtyRowData( row );
		if ( ! data.key ) {
			return;
		}
		const wrap = document.createElement( 'p' );
		const label = document.createElement( 'label' );
		const input = document.createElement( 'input' );
		input.type = 'text';
		input.inputMode = 'decimal';
		input.id = 'perfqty-test-' + i;
		input.dataset.key = data.key;
		input.value = perfqtyPanel.typed[ data.key ] ?? '';
		label.htmlFor = input.id;
		label.textContent =
			( data.label || data.key ) +
			( data.unit ? ' (' + data.unit + ')' : '' ) +
			' ';
		const error = document.createElement( 'span' );
		error.className = 'description';
		error.dataset.errorFor = data.key;
		error.style.color = '#b32d2e';
		wrap.append( label, input, ' ', error );
		perfqtyPanel.fields.appendChild( wrap );
	} );
}

function perfqtyShowMessage( text, items ) {
	const results = perfqtyPanel.results;
	results.textContent = '';
	const p = document.createElement( 'p' );
	p.textContent = text;
	results.appendChild( p );
	if ( items ) {
		const ul = document.createElement( 'ul' );
		items.forEach( ( item ) =>
			ul.appendChild( document.createElement( 'li' ) ).append( item )
		);
		results.appendChild( ul );
	}
}

function perfqtyFieldLabel( path ) {
	const field = document.getElementById(
		'perfqty-f-' + path.replace( /\./g, '-' )
	);
	const label = field
		? document.querySelector( 'label[for="' + field.id + '"]' )
		: null;
	return label ? label.textContent.trim() + ': ' : '';
}

function perfqtyShowError( error ) {
	const labels = perfqtySettings.labels;
	const errors = error?.data?.errors ?? {};
	if ( error?.code === 'perfqty_bad_definition' ) {
		perfqtyShowMessage(
			labels.fixFirst,
			Object.keys( errors ).map(
				( path ) => perfqtyFieldLabel( path ) + errors[ path ]
			)
		);
	} else if ( error?.code === 'perfqty_bad_input' ) {
		perfqtyShowMessage( error.message );
		Object.keys( errors ).forEach( ( key ) => {
			const span = perfqtyPanel.fields.querySelector(
				'[data-error-for="' + key + '"]'
			);
			if ( span ) {
				span.textContent = errors[ key ];
			}
		} );
	} else if ( error?.code === 'perfqty_formula_failed' ) {
		perfqtyShowMessage(
			labels.inLine
				.replace( '%1$s', error.message )
				.replace( '%2$d', String( error.data.line ) )
		);
	} else {
		perfqtyShowMessage( labels.unreachable );
	}
}

function perfqtyRunTest() {
	const inputs = {};
	perfqtyPanel.fields.querySelectorAll( 'input' ).forEach( ( input ) => {
		inputs[ input.dataset.key ] = input.value;
		perfqtyPanel.typed[ input.dataset.key ] = input.value;
	} );
	perfqtyPanel.fields
		.querySelectorAll( '[data-error-for]' )
		.forEach( ( span ) => ( span.textContent = '' ) );
	window.wp
		.apiFetch( {
			path: perfqtySettings.route,
			method: 'POST',
			data: {
				calculator: perfqtySettings.post,
				definition: perfqtyDefinition(),
				inputs,
			},
		} )
		.then( ( answer ) =>
			drawList( perfqtyPanel.results, answer, perfqtySettings.list )
		)
		.catch( perfqtyShowError );
}

function perfqtySetupPanel() {
	const panel = document.querySelector( '[data-perfqty-test-panel]' );
	const heading = document.createElement( 'h3' );
	heading.textContent = perfqtySettings.labels.testHeading;
	perfqtyPanel.fields = document.createElement( 'div' );
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button';
	button.textContent = perfqtySettings.labels.test;
	perfqtyPanel.results = document.createElement( 'div' );
	perfqtyPanel.results.setAttribute( 'aria-live', 'polite' );
	panel.append( heading, perfqtyPanel.fields, button, perfqtyPanel.results );
	button.addEventListener( 'click', perfqtyRunTest );
	perfqtyRebuildTestFields();
}

if (
	perfqtySettings &&
	document.querySelector( '[data-perfqty-rows="inputs"]' )
) {
	perfqtySetupRows( 'inputs' );
	perfqtySetupRows( 'lines' );
	perfqtySetupPanel();
	document.addEventListener( 'input', perfqtyOnLabelInput );
	document.addEventListener( 'change', ( event ) => {
		if ( event.target.closest?.( '[data-perfqty-rows="inputs"]' ) ) {
			perfqtyRebuildTestFields();
		}
	} );
}
} )();
