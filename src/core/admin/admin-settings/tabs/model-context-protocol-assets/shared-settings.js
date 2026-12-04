/**
 * Fills in the AI apps connected to the site in the box at the top of each MCP
 * settings tab ("Settings for all connected AI apps").
 *
 * The page draws the box from WordPress's kept copy of the list, which lasts
 * five minutes, so it never waits on the MCP server. This reads the current
 * list after the page loads. When the read fails, the box stays as drawn.
 *
 * @since <version>
 */
( function () {
	function itemText( format, connection ) {
		// One pass, with a function, so a name that contains "%2$s" or "$&" is shown as written.
		const values = { 1: connection.name, 2: connection.connected_by.name };
		return format.replace( /%([12])\$s/g, function ( placeholder, position ) {
			return values[ position ];
		} );
	}

	function isConnection( connection ) {
		return connection && 'string' === typeof connection.name && connection.connected_by && 'string' === typeof connection.connected_by.name;
	}

	function show( list, connections ) {
		list.replaceChildren(
			...connections.map( function ( connection ) {
				const item = document.createElement( 'li' );
				item.textContent = itemText( list.dataset.itemFormat, connection );
				return item;
			} )
		);
		list.hidden = 0 === connections.length;
	}

	function load( list ) {
		return fetch( list.dataset.endpoint, {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': list.dataset.nonce },
		} )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( body ) {
				const connections = body && body.success && body.data ? body.data.connections : null;
				if ( Array.isArray( connections ) && connections.every( isConnection ) ) {
					show( list, connections );
				}
			} )
			.catch( function () {} );
	}

	document.querySelectorAll( '[data-automator-mcp-shared-ais]' ).forEach( load );
}() );
