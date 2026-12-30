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
