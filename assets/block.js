( function ( wp, config ) {
	'use strict';

	const { createElement: el, useState, useEffect } = wp.element;
	const { __ } = wp.i18n;

	function Edit( { attributes, setAttributes, isSelected } ) {
		const id = attributes.id;
		const [ calculators, setCalculators ] = useState( null );
		const wanted = isSelected || ! id;
		const blockProps = wp.blockEditor.useBlockProps();

		useEffect( () => {
			if ( ! wanted || calculators !== null ) {
				return;
			}
			wp.apiFetch( { path: '/performant-quantity/v1/calculators' } ).then(
				setCalculators,
				() => setCalculators( [] )
			);
		}, [ wanted, calculators ] );

		const children = [];
		if ( ! wanted ) {
			children.push(
				el(
					'p',
					{ key: 'n' },
					__(
						'Quantity calculator',
						'performant-quantity-calculator-for-woocommerce'
					) +
						' #' +
						id
				)
			);
		} else if ( calculators === null ) {
			children.push( el( wp.components.Spinner, { key: 's' } ) );
		} else if ( ! calculators.length ) {
			children.push(
				el(
					'p',
					{ key: 'e' },
					__(
						'No calculators are published yet.',
						'performant-quantity-calculator-for-woocommerce'
					)
				)
			);
			if ( config.canManage ) {
				children.push(
					el(
						'a',
						{ key: 'l', href: config.screenUrl },
						__(
							'Calculators',
							'performant-quantity-calculator-for-woocommerce'
						)
					)
				);
			}
		} else {
			const found = calculators.find( ( c ) => c.id === id );
			if ( id && ! found ) {
				children.push(
					el(
						'p',
						{ key: 'u' },
						__(
							'This calculator is not published.',
							'performant-quantity-calculator-for-woocommerce'
						)
					)
				);
			}
			const options = calculators.map( ( c ) => ( {
				value: String( c.id ),
				label: c.name,
			} ) );
			children.push(
				el( wp.components.SelectControl, {
					key: 'c',
					label: __(
						'Calculator',
						'performant-quantity-calculator-for-woocommerce'
					),
					value: String( id ),
					options: [
						{
							value: '0',
							label: __(
								'Choose a calculator',
								'performant-quantity-calculator-for-woocommerce'
							),
						},
					].concat( options ),
					onChange: ( v ) =>
						setAttributes( { id: parseInt( v, 10 ) || 0 } ),
				} )
			);
			if ( found ) {
				children.push( el( 'p', { key: 'f' }, found.name ) );
			}
		}
		return el( 'div', blockProps, children );
	}

	wp.blocks.registerBlockType( 'performant/quantity-calculator', {
		apiVersion: 3,
		title: __(
			'Quantity calculator',
			'performant-quantity-calculator-for-woocommerce'
		),
		icon: 'calculator',
		category: 'widgets',
		attributes: { id: { type: 'integer', default: 0 } },
		supports: { html: false },
		edit: Edit,
		save() {
			return null;
		},
	} );
} )( window.wp, window.perfqtyBlock || {} );
