( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var c = wp.components;
	var TEXT = 'performant-team-directory';

	function Edit( props ) {
		var attrs = props.attributes;
		var set = props.setAttributes;
		var blockProps = wp.blockEditor.useBlockProps();

		var departments = wp.data.useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'perfteam_dept', { per_page: 100, hide_empty: false } );
		}, [] );
		var deptOptions = [ { label: __( 'All departments', TEXT ), value: '' } ].concat(
			( departments || [] ).map( function ( term ) {
				return { label: term.name, value: term.slug };
			} )
		);

		function toggle( key, label ) {
			return el( c.ToggleControl, {
				label: label,
				checked: !! attrs[ key ],
				onChange: function ( value ) {
					var next = {};
					next[ key ] = value;
					set( next );
				},
				__nextHasNoMarginBottom: true,
			} );
		}

		var controls = [
			el( c.SelectControl, {
				key: 'layout',
				label: __( 'Layout', TEXT ),
				value: attrs.layout,
				options: [
					{ label: __( 'Grid', TEXT ), value: 'grid' },
					{ label: __( 'List', TEXT ), value: 'list' },
				],
				onChange: function ( value ) {
					set( { layout: value } );
				},
				__nextHasNoMarginBottom: true,
			} ),
		];
		if ( 'grid' === attrs.layout ) {
			controls.push(
				el( c.RangeControl, {
					key: 'columns',
					label: __( 'Members per line', TEXT ),
					value: attrs.columns,
					min: 1,
					max: 5,
					onChange: function ( value ) {
						set( { columns: value } );
					},
					__nextHasNoMarginBottom: true,
				} )
			);
		}
		controls.push(
			el( c.SelectControl, {
				key: 'department',
				label: __( 'Department', TEXT ),
				value: attrs.department,
				options: deptOptions,
				onChange: function ( value ) {
					set( { department: value } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el( c.SelectControl, {
				key: 'orderBy',
				label: __( 'Order', TEXT ),
				value: attrs.orderBy,
				options: [
					{ label: __( 'Your order', TEXT ), value: 'manual' },
					{ label: __( 'Name', TEXT ), value: 'name' },
					{ label: __( 'Random', TEXT ), value: 'random' },
				],
				help:
					'random' === attrs.orderBy
						? __(
								'A page-cache plugin may show the same order to every visitor until the cache is cleared.',
								TEXT
						  )
						: undefined,
				onChange: function ( value ) {
					set( { orderBy: value } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el( c.SelectControl, {
				key: 'headingLevel',
				label: __( 'Name heading', TEXT ),
				value: String( attrs.headingLevel ),
				options: [
					{ label: 'H2', value: '2' },
					{ label: 'H3', value: '3' },
					{ label: 'H4', value: '4' },
				],
				onChange: function ( value ) {
					set( { headingLevel: parseInt( value, 10 ) } );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el( 'div', { key: 'toggles' }, [
				toggle( 'showBio', __( 'Show bio', TEXT ) ),
				toggle( 'showContact', __( 'Show contact details', TEXT ) ),
				toggle( 'showFilter', __( 'Show the department filter', TEXT ) ),
				el( c.ToggleControl, {
					key: 'linkToPage',
					label: __( 'Link names to member pages', TEXT ),
					help: __( 'Names link only when Team Members → Settings gives each member a page.', TEXT ),
					checked: !! attrs.linkToPage,
					onChange: function ( value ) {
						set( { linkToPage: value } );
					},
					__nextHasNoMarginBottom: true,
				} ),
			] )
		);

		return el(
			'div',
			blockProps,
			el(
				wp.blockEditor.InspectorControls,
				null,
				el( c.PanelBody, { title: __( 'Settings', TEXT ) }, el( c.__experimentalVStack || 'div', { spacing: 4 }, controls ) )
			),
			el( wp.serverSideRender, { block: 'performant/team-directory', attributes: attrs } )
		);
	}

	wp.blocks.registerBlockType( 'performant/team-directory', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
