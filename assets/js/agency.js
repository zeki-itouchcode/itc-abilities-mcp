/* Snapshots never leave the browser. Files cannot supply markup or navigation. */
( () => {
	const panel = document.querySelector( '[data-itc-agency]' );
	if ( ! panel ) return;
	const output = panel.querySelector( '.itc-sites' );
	const error = panel.querySelector( '[role=alert]' );
	const template = panel.querySelector( 'template' );
	let sequence = 0;
	panel.querySelector( 'input[type=file]' ).addEventListener( 'change', async ( event ) => {
		const request = ++sequence;
		const sites = new Map();
		const files = Array.from( event.target.files );
		output.replaceChildren();
		error.hidden = files.length <= 100;
		if ( ! error.hidden ) return;
		const now = Date.now() / 1000;
		for ( const file of files ) {
			try {
				if ( file.size > 16384 ) throw new Error();
				const row = JSON.parse( await file.text() );
				const url = new URL( row.site );
				const keys = [ 'active', 'approved', 'connections', 'pending', 'rejected', 'restored', 'roles', 'observed', 'nextExpiry' ];
				if ( url.protocol !== 'https:' || url.username || url.password || url.search || url.hash ||
					typeof row.paused !== 'boolean' || row.observed <= 0 || row.observed > now + 60 ||
					! keys.every( k => Number.isSafeInteger( row[ k ] ) && row[ k ] >= 0 ) ) throw new Error();
				const site = url.host + url.pathname;
				if ( ! sites.has( site ) || sites.get( site ).observed < row.observed ) sites.set( site, row );
			} catch {
				if ( request === sequence ) error.hidden = false;
			}
		}
		if ( request !== sequence ) return;
		for ( const [ site, row ] of Array.from( sites ).sort( ( a, b ) => b[ 1 ].pending - a[ 1 ].pending ) ) {
			const card = template.content.cloneNode( true );
			card.querySelector( 'h3' ).textContent = site;
			card.querySelector( 'time' ).textContent = new Date( row.observed * 1000 ).toLocaleString();
			card.querySelector( 'strong' ).hidden = ! row.paused;
			card.querySelector( 'mark' ).hidden = now - row.observed < 86400 && ( ! row.active || row.nextExpiry > now );
			for ( const field of card.querySelectorAll( '[data-count]' ) ) field.textContent = row[ field.dataset.count ];
			output.append( card );
		}
	} );
} )();
