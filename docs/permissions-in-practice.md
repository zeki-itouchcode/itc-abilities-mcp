# Why a publishing Editor received an HTTP 403

*Technical article draft · Reproduced on disposable WordPress 7.2 with synthetic content.*

In the Playground run, WordPress said the Editor could publish both posts. The MCP client created both drafts. Its request to preview publication returned HTTP 403 on each one.

The difference was visible in the three checks I used. The Editor had the WordPress capability. The app’s connection exposed only draft creation. The transport refused the publication request before it could return a preview. Both rows were still drafts when I read them back.

The [fixture](../playground/demo.mjs) deliberately omits the argument that would apply publication. Testing the preview denial avoids a public change even if the wrong permission slips through. The test also checks the HTTP error code and the saved author. A failed request on its own would leave open the possibility of a broken session.

For a real setup I would first grant **Create new drafts** on a dedicated test account. In Connections, **Test AI access** checks the next authenticated ability list. Then I would ask for a single draft with a unique title, open it in WordPress and verify the author and status. I would test the publication boundary on the disposable site.

One important limit is the endpoint. The filtered response describes the ITC connection. A separate Adapter server has its own rules. [Review both routes](default-server-test.md) before relying on the result.

---

# The permission that should disappear after a suggestion

*Technical article draft · Synthetic Workshop page. Illustrations are isolated WordPress admin cards.*

An assistant needed to read the Workshop page to suggest a clearer introduction. Once the suggestion arrived, it no longer needed the page. The administrator still needed the original wording, the proposed wording and a way to reject a stale edit.

![WordPress request for one page and one suggestion](../.wordpress-org/screenshot-2.png)

The experiment used a dedicated connection limited to the two request tools plus Find, Inspect and Propose. Before approval only the request tools appeared. Approval exposed one page. Once the client submitted its text, the only tool left in discovery was the receipt lookup.

The stored suggestion has a slot identified by assignment and page. Two equivalent requests with a different property order resolve to the same suggestion while the normal assignment remains active. A different suggestion cannot replace that slot. For a one-use request the client can check its receipt without reading the page again.

![The administrator compares the original and suggested wording before the live edit](../.wordpress-org/screenshot-3.png)

Two approval processes competed for one suggestion on MySQL. The final row contained a single decision. In a separate run, a deliberately suppressed receipt update rolled back the post change. Losing the response after a successful commit is a different failure. The connector rereads the receipt and post before reporting success. It never issues a second edit to find out.

The [test setup](field-review.md) controls the database and plugin inputs. An email, webhook or search index update from a third-party save hook can outlive a rollback. Use a disposable site with outbound effects disabled for the first rehearsal.
