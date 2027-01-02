/*
 * The calculator editor: row buttons, key suggestions and the test panel (SPEC §8 F1).
 * Built with list.js into assets/editor.js by bin/build. Settings come from perfqtyEditor.
 */
/* global drawList, perfqtyTicked, perfqtyChoiceExtra, perfqtyChoiceRowAdded, perfqtyChoiceSetup, perfqtyChoiceControl, perfqtyRebuildChoices, perfqtyButtonName, perfqtyButtonContent */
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

// A field's id from its name: perfqty[inputs][0][key] is perfqty-f-inputs-0-key.
function perfqtyIdFromName( name ) {
	return (
		'perfqty-f-' +
		name
			.replace( /^perfqty\[/, '' )
			.replace( /\]$/, '' )
			.replace( /\]\[/g, '-' )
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
		// The options table and the condition's boxes are read by editor-choice.js.
		if (
			! field.disabled &&
			/^perfqty\[[a-z]+\]\[\d+\]\[[a-z_]+\]$/.test( field.name )
		) {
			data[ perfqtyFieldName( field ) ] = perfqtyValue( field );
		}
	} );
	perfqtyChoiceExtra( row, data );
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

// WooCommerce's product picker draws a select2 box with no name of its own: name it by its (screen-reader) label.
function perfqtyNamePickers( root ) {
	root.querySelectorAll( 'select.wc-product-search' ).forEach( ( select ) => {
		const label = root.querySelector( 'label[for="' + select.id + '"]' );
		const box = select.parentNode.querySelector(
			'.select2-selection__rendered'
		);
		if ( label && box ) {
			// Write only what changed: the observer below watches this table, so a rewrite would trigger itself forever.
			const text = label.textContent.replace(
				/\d+/,
				select.name.match( /\[(\d+)\]/ )[ 1 ] * 1 + 1
			);
			if ( label.textContent !== text ) {
				label.textContent = text;
			}
			label.id = select.id + '-label';
			box.setAttribute( 'aria-labelledby', label.id );
		}
	} );
}

function perfqtyRenumber( group ) {
	const singular = perfqtySettings.singular[ group ];
	perfqtyRows( group ).forEach( ( row, i ) => {
		row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
			field.name = field.name.replace(
				/^(perfqty\[[a-z]+\])\[\d+\]/,
				'$1[' + i + ']'
			);
			if ( field.id ) {
				const id =
					perfqtyIdFromName( field.name ) +
					( field.dataset.perfqtyIdSuffix ?? '' );
				row.querySelectorAll( 'label[for="' + field.id + '"]' ).forEach(
					( label ) => ( label.htmlFor = id )
				);
				field.id = id;
			}
		} );
		perfqtyNamePickers( row );
		row.querySelectorAll( ':scope > td > [data-perfqty-action]' ).forEach(
			( button ) => {
				const text =
					perfqtySettings.labels[ button.dataset.perfqtyAction ];
				perfqtyButtonName(
					button,
					text
						.replace( '%1$s', singular )
						.replace( '%2$d', String( i + 1 ) )
				);
			}
		);
		// Not `disabled`: a disabled button would drop the focus of a row moved to an end.
		row.querySelector(
			':scope > td > [data-perfqty-action="up"]'
		).setAttribute( 'aria-disabled', String( i === 0 ) );
		row.querySelector(
			':scope > td > [data-perfqty-action="down"]'
		).setAttribute(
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
	perfqtyButtonContent( button, text, text );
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
		} else if ( field.classList.contains( 'wc-product-search' ) ) {
			field.textContent = '';
		} else if ( field.tagName === 'SELECT' ) {
			field.selectedIndex = 0;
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
		perfqtyChoiceRowAdded( group, row );
		window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
		perfqtyNamePickers( row );
		row.querySelector( 'input[type="text"], select' )?.focus();
		perfqtyRebuildTestFields();
	} );
	table.addEventListener( 'click', ( event ) =>
		perfqtyOnRowClick( event, group )
	);
	perfqtyRenumber( group );
	// WooCommerce's script draws the pickers, maybe after ours: name each box as it appears.
	new window.MutationObserver( () => perfqtyNamePickers( table ) ).observe(
		table,
		{ childList: true, subtree: true }
	);
	perfqtyNamePickers( table );
}

/* ---- Key suggestions ---- */

function perfqtySuggest( label, taken, reserved = perfqtyReserved ) {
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
		taken.includes( candidate ) || reserved.includes( candidate );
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
		row.hasAttribute( 'data-perfqty-option-row' ) ||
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

const perfqtyPanel = {
	typed: {},
	units: {},
	ticked: [],
	fields: null,
	results: null,
};

// The test panel's unit switch for a number input with other units (F11).
function perfqtyUnitControl( data ) {
	const select = document.createElement( 'select' );
	select.dataset.unitKey = data.key;
	select.setAttribute(
		'aria-label',
		perfqtySettings.units.labels.unitFor.replace(
			'%s',
			data.label || data.key
		)
	);
	[ data.unit || '' ]
		.concat( data.units.map( ( u ) => u.unit ) )
		.forEach( ( name, n ) => select.add( new window.Option( name, n ) ) );
	select.value = perfqtyPanel.units[ data.key ] ?? '0';
	return select;
}

function perfqtyRebuildTestFields() {
	perfqtyRebuildChoices();
	if ( ! perfqtyPanel.fields ) {
		return;
	}
	perfqtyPanel.fields
		.querySelectorAll( '[data-key]' )
		.forEach(
			( input ) =>
				( perfqtyPanel.typed[ input.dataset.key ] = input.value )
		);
	perfqtyPanel.fields
		.querySelectorAll( '[data-unit-key]' )
		.forEach(
			( select ) =>
				( perfqtyPanel.units[ select.dataset.unitKey ] = select.value )
		);
	perfqtyPanel.fields.textContent = '';
	perfqtyRows( 'inputs' ).forEach( ( row, i ) => {
		const data = perfqtyRowData( row );
		if ( ! data.key ) {
			return;
		}
		const wrap = document.createElement( 'p' );
		const label = document.createElement( 'label' );
		const input =
			data.type === 'choice'
				? perfqtyChoiceControl( row, perfqtyPanel.typed[ data.key ] )
				: document.createElement( 'input' );
		if ( data.type !== 'choice' ) {
			input.type = 'text';
			input.inputMode = 'decimal';
		}
		input.id = 'perfqty-test-' + i;
		input.dataset.key = data.key;
		if ( data.type !== 'choice' ) {
			input.value = perfqtyPanel.typed[ data.key ] ?? '';
		}
		label.htmlFor = input.id;
		label.textContent =
			( data.label || data.key ) +
			( data.unit ? ' (' + data.unit + ')' : '' ) +
			' ';
		const error = document.createElement( 'span' );
		error.className = 'description';
		error.dataset.errorFor = data.key;
		error.style.color = '#b32d2e';
		wrap.append( label, input, ' ' );
		if ( data.type !== 'choice' && data.units ) {
			wrap.append( perfqtyUnitControl( data ), ' ' );
		}
		wrap.append( error );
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
	const units = {};
	perfqtyPanel.fields.querySelectorAll( '[data-key]' ).forEach( ( input ) => {
		inputs[ input.dataset.key ] = input.value;
		perfqtyPanel.typed[ input.dataset.key ] = input.value;
	} );
	perfqtyPanel.fields
		.querySelectorAll( '[data-unit-key]' )
		.forEach( ( select ) => {
			units[ select.dataset.unitKey ] = Number( select.value );
			perfqtyPanel.units[ select.dataset.unitKey ] = select.value;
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
				units,
				samples: perfqtyPanel.ticked,
			},
		} )
		.then( ( answer ) => {
			drawList(
				perfqtyPanel.results,
				answer,
				perfqtySettings.list,
				() => {
					perfqtyPanel.ticked = perfqtyTicked( perfqtyPanel.results );
					perfqtyRunTest();
				}
			);
			perfqtyPanel.ticked = perfqtyTicked( perfqtyPanel.results );
		} )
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
	perfqtyChoiceSetup();
	perfqtySetupPanel();
	document.addEventListener( 'input', perfqtyOnLabelInput );
	document.addEventListener( 'change', ( event ) => {
		if ( event.target.closest?.( '[data-perfqty-rows="inputs"]' ) ) {
			perfqtyRebuildTestFields();
		}
	} );
}
