# Restaurant Ordering System design previews

Open [index.html](index.html) in a current browser with JavaScript enabled. You can copy or share that file by itself. Its styles, scripts, fonts, images, and Blueprint panel are embedded, so it opens directly from the file system offline.

The preview selector switches between sample staff roles and the main review destinations. Use the workspace navigation for the pages available to the selected role. Open the avatar menu and choose **Theme** to switch between Black & Silver and Soft White & Silver. Dark is the default. **Preview preferences** demonstrate an account default and a device override. The browser can remember those settings, success toast choices, and dashboard widget selections for each sample role.

| Preview | What to try |
| --- | --- |
| [Admin Dashboard](index.html#admin) | Change the sales period and selected day. Review sales and order charts, recent orders, best-selling items, Activity Trail, and Admin shortcuts. |
| [Manager Dashboard](index.html#manager) | Open a service-queue order, review operational metrics, and switch to Menu Items. Manager access is limited to the current role permissions. |
| [Cashier Dashboard](index.html#cashier) | Open a Ready order or use **Create order**. Review status counts, recent orders, and Cash and GCash summaries. |
| [Orders & Payments](index.html#orders) | Search by order number, apply filters, open details, and try a permitted transition. **ORD-1048** is unpaid. Try an insufficient Cash amount or an incorrect GCash amount before recording payment. **Refresh** demonstrates a local update while keeping the filters. |
| [Staff Accounts](index.html#staff) | Select Admin to add a sample account or confirm a status change for another staff account. Review the explanation on the current account row. |
| [Menu Categories](index.html#categories) | Select Admin to add a category or search by name. Assigned item counts use the shared sample catalog. |
| [Menu Items](index.html#menu) | Search, filter, paginate, add or edit sample items, and change availability. Choose a picture to see the staged preview. The review selector uses Manager for this view when opened from Cashier. |
| [Reports](index.html#reports) | Select Admin. Apply a date range and compare gross tender, order value, and change. Open a payment’s order, review best-selling items, or print the applied range. |
| [Activity Trail](index.html#activity) | Select Admin to review timestamps, staff, source event keys, and descriptions. Create or change an order, then look for the new entry. |
| [My Profile](index.html#profile) | Edit the sample profile, stage a picture, or try the password and deletion flows. Open **Other account screens in this prototype** to review the legacy profile, verification, and password confirmation. |
| [Staff sign-in](index.html#login) | Choose a sample staff persona to fill the login form. Review password recovery from **Forgot Password**. **Remember me** keeps the selected persona when opening the preview without a destination. |
| [Mobile Dashboard](index.html#mobile) | Open the slide-out navigation, inspect the staff section and account actions, and use mobile order search and status filters. The desktop browser frames the narrow layout for comparison. |

At desktop width, collapse the sidebar and hover or focus an icon to see its label. On a narrow window the sidebar becomes a drawer, lists become record cards, and details use the full viewport. Use **Escape** to dismiss overlays. The bell shows notifications for the selected role and opens the full sample history. Dashboard **Customize** changes eligible secondary widgets. The **Blueprint** control opens the revised proposal in the same file.

## Sample data and proposed behavior

The preview uses the source-verified seed menu names and prices alongside extra photo examples. Orders, payments, notifications, and credentials are sample data. The dashboards, order details, and reports read from the same sample order ledger. The seven-day charts illustrate a separate sample period. Reloading restores sample records and account details. Browser preferences may remain saved. Production integration decisions are documented in the [redesign blueprint](../docs/REDESIGN_PROPOSAL.md).

## Preview assets

The four illustrative dish photos were generated with ImageGen. Each prompt specified a single plated dish on a matte black restaurant tabletop, photographed at a 35-degree angle without branding or text. The subjects are [seared salmon](assets/salmon.png), [sliced sirloin](assets/steak.png), [wild mushroom pappardelle](assets/pasta.png), and [burrata with heirloom tomato](assets/salad.png). The bundled [Inter license](assets/Inter-OFL.txt) and [Playfair Display license](assets/PlayfairDisplay-OFL.txt) cover the local fonts.
