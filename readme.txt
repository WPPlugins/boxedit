=== BoxEdit ===
Contributors: walletup
Donate link: https://walletup.app/
Tags: admin menu, menu editor, dashboard, organize, admin
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See every admin menu as colorful boxes. Drag, rename, recolor, hide and regroup any of them, including the ones plugins add later.

== Description ==

The WordPress admin menu grows with every plugin you add, in whatever order each plugin chose. BoxEdit gives you two things.

**Your boxes.** One page shows every menu and every page inside it, grouped in colored boxes. Type a few letters to find a page, press Enter to open it. Anyone who signs in gets this page for the menus they are allowed to use.

**Arrange the menu.** Drag menus between boxes, drop one menu inside another, rename anything, pick an icon and a color, choose which roles see an item, and decide how each box shows in the side menu: as a titled section, as a plain divider, or folded into a single menu. A live preview shows the side menu as you work, for any role. Save, and the side menu follows your boxes on every admin page.

Sort for me groups the whole menu with one click. It reads what each plugin says about itself, its name, description and tags, and what each post type declares. It also learns from you: every time you save, it remembers where you put things, which plugin's menus you keep together and which words go with which box, and the next sort follows your way of working. Each item shows why it landed where it did. You look it over and save.

**See it as any role.** Pick a role and the boxes page shows exactly what someone with that role sees: only the items and pages that role is allowed to open, in your order. The preview on the Arrange screen does the same.

= Works with any menu =

BoxEdit reads the menu WordPress builds on each page, after every plugin has added its own. It never moves a page or changes its address. WordPress keeps its own menu for permissions and for loading pages, and BoxEdit only redraws the side menu at the moment it is drawn. That is why a settings page you move out of Settings still opens, still checks permissions the same way, and still lights up as the current page in its new place.

Menus that plugins add later are sorted into the right box by the same reading, or go next to where WordPress would put them, or into a box you choose. They show as New the next time you arrange. Menus from plugins you switch off keep their place and come back to it when the plugin returns.

= Safe to try =

* Nothing changes in the side menu until you save.
* Every save keeps the one before it. Earlier versions are one click away.
* Hiding an item takes it out of the side menu only. The page still opens for anyone allowed to use it.
* BoxEdit always stays in an administrator's menu, even when hidden, so you can always come back.
* Arranging needs the `manage_boxedit` capability. Administrators always have it and can give it to other roles on the Arrange screen. Everyone else only sees their own boxes.
* See it as and the Arrange preview offer a role when you already have all of its permissions, or when you are allowed to give that role to users.
* If you can arrange the menu, you can see the WordPress menu on the page you are on: open Boxes in the top toolbar and choose Show the WordPress menu here. The Your boxes page has the same button, which stays there when Show BoxEdit in the top toolbar is off.
* Define `BOXEDIT_DISABLE` as true in wp-config.php to switch the side menu changes off entirely.

= For developers =

* Filters: `boxedit_layout`, `boxedit_nodes`, `boxedit_built_menu`, `boxedit_sort_rules`, `boxedit_capability`, `boxedit_view_capability`, `boxedit_active`.
* Action: `boxedit_saved`.
* WP-CLI: `wp boxedit list`, `wp boxedit export`, `wp boxedit import <file>`, `wp boxedit sort --save`, `wp boxedit reset`. On a multisite network, add `--menu=network` for the network admin menu.
* Multisite: the network admin menu has its own boxes, arranged from the network admin.

== Installation ==

1. Upload the `boxedit` folder to `/wp-content/plugins/`, or install the zip from Plugins, Add New.
2. Activate BoxEdit.
3. Open BoxEdit in the admin menu to see your boxes, then press Arrange the menu.

== Frequently Asked Questions ==

= Does hiding a menu stop people from opening the page? =

No. It only takes the item out of the side menu. WordPress still decides who may open each page, exactly as before.

= What happens when I deactivate BoxEdit? =

The side menu goes back to the WordPress menu straight away. Your arrangement stays saved until you delete the plugin.

= Can each role have its own menu? =

Each box and each item can be shown to everyone or to chosen roles only. The preview on the Arrange screen shows the menu as a role sees it, for any role whose permissions you have yourself or that you are allowed to give to users.

= Does BoxEdit contact any outside service? =

No. Your boxes, versions and what Sort for me learns stay in your WordPress database. If you paste an image address as an icon, each browser that shows that icon loads the image from that address.

== Screenshots ==

1. Your boxes: every menu and every page inside it, grouped in colored boxes, with the side menu arranged to match.
2. Arrange the menu: drag menus between boxes, with a live side menu preview on the right.
3. Sort for me says why each item landed where it did. Site Kit's menu name says nothing, so BoxEdit read what the plugin says about itself.
4. See it as any role. This is the exact menu someone with the Editor role gets, side menu included.
5. Pick any icon for a box or a single item, or paste an image address or SVG code.
6. Both screens on a phone.

== Changelog ==

= 1.3.3 =
* Fixed: hiding, renaming or moving Customize, Header or Background under Appearance now holds on every admin page. WordPress puts the address of the current page inside those links, so BoxEdit took them for new items on each page and kept a row for every one. Rows left from before are folded into one the next time BoxEdit reads the menu.
* Fixed: when the database refuses a save, BoxEdit says so. It used to say the menu was saved. The arrangement you had is kept as an earlier version before anything changes.
* Fixed: `wp boxedit list` also takes control characters out of the key column.
* Improved: a pasted SVG icon loses any attribute that points to an outside address, written plainly or in code.
* Fixed: the WP-CLI commands can now reach the network admin menu of a multisite, with `--menu=network`. The old `--context` option clashed with one of WP-CLI's own and always stopped with an error.

= 1.3.2 =
* Fixed: the BoxEdit link on the Plugins screen opens its page directly, without a redirect.

= 1.3.1 =
* Fixed: on WordPress 7.2 the side menu icons take their box colour again. WordPress 7.2 draws most menu icons as SVG, and BoxEdit only coloured the older font icons.
* Fixed: icons that plugins supply as SVG images, such as WPForms and WP Mail SMTP, take their box colour as well.
* Fixed: on WordPress 7.2 the boxes page and the Arrange preview show a menu's own icon in place of its first letter.

= 1.3.0 =
* Improved: See it as and the Arrange preview offer only roles whose permissions you already have or that you may give to users, and only on the BoxEdit screen.
* Improved: a pasted SVG icon is rebuilt from a list of safe shapes and attributes before it is saved, and an image address has to be a secure https address.
* Improved: every request BoxEdit answers checks its security token first, then your permission, then the data.
* Changed: to see the WordPress menu on one page, choose Show the WordPress menu here under Boxes in the toolbar or on the Your boxes page. The `?boxedit=off` address no longer does this.
* Changed: the BoxEdit menu item now sits below Settings.
* Changed: translations come from translate.wordpress.org.
* Fixed: a name with &, < or > reads the same everywhere. Side menu headings, the Arrange screen, the preview, the list of earlier versions and WP-CLI showed the HTML code for those characters instead.
* Fixed: on a server without the mbstring PHP extension, the boxes page stopped with a fatal error.
* Fixed: when another plugin adds a menu with a script in its address, title or icon, the script stays out of your boxes and the side menu.
* Fixed: BoxEdit only remembers closed boxes that exist, and drops anything else sent in their place.
* Fixed: when a plugin draws its own menu icon and its page address holds a dot or a colon, the icon you pick now replaces it.
* Fixed: control characters hidden in a menu name are removed, so WP-CLI prints only the text.

= 1.2.1 =
* Fixed: Sort for me matched short words inside longer ones, so a tables plugin tagged "spreadsheet" landed with search engines because of "ads". A word now counts only where a word starts, and tables go with content.
* Fixed: on a phone the Boxes shortcut no longer forces its way into the top toolbar. With other plugins adding their own, the toolbar ran out of room and pushed the account picture down over the page.

= 1.2.0 =
* New: both BoxEdit screens open with a header that carries the BoxEdit mark and its maker, WalletUp.
* Improved: one set of buttons, fields, menus and notes across every BoxEdit screen and dialog, with WalletUp purple for the main action.
* Fixed: every icon sits in the middle of its button. The "Show the pages inside" icon rode almost ten pixels high.
* Fixed: on a phone the Arrange toolbar gives Save the whole first row and shares the second between the five tools, so none of them ends up alone.

= 1.1.0 =
* New: Sort for me reads each plugin's own description and tags and each post type's declaration, learns from every arrangement you save, and says why each item landed where it did.
* New: plugin menus added later can be sorted into the right box by themselves. This is now the default.
* New: See it as any role on the boxes page, and an exact role preview on the Arrange screen built from each role's real capabilities.
* New: the `manage_boxedit` capability, with a setting for which roles may arrange the menu.
* Improved: the "Show the pages inside" button turns into "Hide the pages inside" and says what changed.
* Improved: the icon list ships with the plugin, so nothing reads files while you work.

= 1.0.0 =
* First release: the boxes page, the Arrange screen with drag and drop, keyboard moves, Sort for me, roles, icons, colors, earlier versions, copies to download and load, WP-CLI commands, and network admin support.
