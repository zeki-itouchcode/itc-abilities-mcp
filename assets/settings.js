const mcpCopyButton = document.getElementById( 'itc-copy-mcp-url' );
const mcpUrl = document.getElementById( 'itc-ability-url' );
const mcpCopyStatus = document.getElementById( 'itc-copy-mcp-status' );

if ( mcpCopyButton && mcpUrl && mcpCopyStatus ) {
	mcpCopyButton.hidden = false;
	mcpCopyButton.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( mcpUrl.value );
			mcpCopyStatus.textContent = mcpCopyStatus.dataset.copied;
		} catch {
			mcpUrl.focus();
			mcpUrl.select();
			mcpCopyStatus.textContent = mcpCopyStatus.dataset.failed;
		}
	} );
}

// Roles: filter the list of roles that can be given access.
document.querySelectorAll( '[data-itc-mcp-filter]' ).forEach( ( input ) => {
	const list = input.closest( 'details' )?.querySelector( '[data-itc-mcp-filter-list]' );
	if ( ! list ) {
		return;
	}
	input.hidden = false;
	input.addEventListener( 'input', () => {
		const query = input.value.trim().toLowerCase();
		list.querySelectorAll( '[data-itc-mcp-filter-item]' ).forEach( ( item ) => {
			item.hidden = '' !== query && ! item.textContent.toLowerCase().includes( query );
		} );
		list.querySelectorAll( 'details' ).forEach( ( group ) => {
			group.open = '' !== query;
		} );
	} );
} );

// Roles: ask for the extra confirmation only once a large role is ticked.
const largeConfirm = document.querySelector( '[data-itc-mcp-large]' );
const largeRoles = document.querySelectorAll( '[data-itc-mcp-large-role]' );
if ( largeConfirm ) {
	const update = () => {
		largeConfirm.hidden = ! [ ...largeRoles ].some( ( box ) => box.checked );
	};
	largeRoles.forEach( ( box ) => box.addEventListener( 'change', update ) );
	update();
}
