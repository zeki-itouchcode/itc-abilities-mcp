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
