=== Expédie Malin for WooCommerce ===
Contributors: expediemalin
Tags: shipping, shipping labels, pickup point, mondial relay, colissimo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ship your WooCommerce orders from France with Mondial Relay, Colissimo, Chronopost, UPS and more. Pickup points at checkout, real prices, tracking.

== Description ==

Expédie Malin for WooCommerce connects your store to [Expédie Malin](https://expediemalin.fr), a French multi-carrier shipping service for online shops. Your orders arrive in Expédie Malin, where you create the labels at negotiated rates, without a carrier contract or subscription. Your customers choose their pickup point at checkout, and get their tracking once the parcel is on its way.

= Connect your store in one click =

Click “Connect my store to Expédie Malin” in WooCommerce > Settings > Expédie Malin, sign in or create your account, and approve the access in WooCommerce. That is all:

* your orders arrive in Expédie Malin, ready to ship;
* the pickup points are set up for your checkout (key, networks, shipping methods with the real price).

= Ship with several carriers =

Mondial Relay, Colissimo, Chronopost, UPS, Colis Privé, DHL Express and FedEx, to France and abroad, compared side by side in Expédie Malin. When a label is created, the order is marked “Completed” in WooCommerce.

= Pickup points at checkout =

* Mondial Relay, Colissimo, Chronopost Chrono Relais and Shop2Shop, UPS Access Point and Colis Privé: each network you enable becomes a WooCommerce shipping method.
* A “Choose a pickup point” button opens a list and an OpenStreetMap map of the nearest points, with distance and opening hours. Choosing a point is required to place the order.
* Logged-in customers find their last pickup point already selected.
* Works with both the classic checkout and the block-based checkout.
* The chosen point arrives in Expédie Malin with the order: carrier, service and point are already selected for the label.

= Real shipping prices =

For each method, choose a fixed price or the Expédie Malin real price based on the cart weight, with an adjustment in euros or as a percentage. Free shipping from a cart amount, packaging weight, and networks hidden when the parcel is too heavy.

= Tracking for your customers =

Once the label is created, the tracking number and link appear in the “order completed” email and in My Account. On the order page, a “Ship with Expédie Malin” button opens the order directly in Expédie Malin.

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. In WooCommerce > Settings > Expédie Malin, click “Connect my store to Expédie Malin”.
3. Sign in to Expédie Malin or create your account, then click “Approve” in WooCommerce.
4. Check the pickup point methods in WooCommerce > Settings > Shipping and adjust their price if you wish.

A step-by-step guide with screenshots (in French) is available at https://expediemalin.fr/guide-point-relais/

== Frequently Asked Questions ==

= Do I need an Expédie Malin account? =

Yes. You create it for free when you connect your store. You pay for your labels only, with no subscription.

= Which countries are supported? =

Shipping from France, to France and abroad depending on the carrier. Pickup points are available in France and, depending on the network, in several European countries.

= Is my key visible to my customers? =

No. The key stays on your server: every call to Expédie Malin is made by WordPress, never by your customer’s browser.

= What happens if Expédie Malin does not respond? =

With the real price, the fixed price of the method applies. The pickup point search shows a clear message and the customer can try again.

== Screenshots ==

1. Pickup point choice at checkout: list and map.
2. The chosen point under the shipping method.
3. Price settings of a pickup point method: fixed or real price.
4. Plugin settings: connection and pickup points.
5. Order page: chosen point, tracking and “Ship with Expédie Malin” button.

== External services ==

This plugin connects your store to the Expédie Malin service. Nothing is sent to Expédie Malin before the store owner connects the store.

= Expédie Malin (app.expediemalin.fr, api.expediemalin.fr) =

* Connection: the “Connect my store” button opens app.expediemalin.fr with your store address. You then approve, in WooCommerce, a REST API access for Expédie Malin (read and write). Expédie Malin uses it to import your orders, mark them completed with their tracking, and fill in this plugin’s settings and pickup point shipping methods.
* Pickup point search at checkout: the network, postcode, city and country typed or entered at checkout, and the store key.
* Real price: the enabled networks, the delivery postcode, city and country, the cart weight, and the store key.
* The plugin itself sends no customer name, email or full address. Orders imported through the WooCommerce access you approve contain the customer’s shipping details, needed to create the labels.

Provided by Expédie Malin: [Terms of service](https://expediemalin.fr/cgv/), [Privacy policy](https://expediemalin.fr/confidentialite/).

= OpenStreetMap tiles (tile.openstreetmap.org) =

Map backgrounds are loaded by the customer’s browser when the pickup point window is opened, which shares the customer’s IP address with OpenStreetMap.

Provided by the OpenStreetMap Foundation: [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

== Changelog ==

= 1.3.0 =
* New name: Expédie Malin for WooCommerce.
* “Connect my store to Expédie Malin” button: one-click connection, then the pickup points are set up automatically.
* Settings page with the connection status.

= 1.2.0 =
* Expédie Malin real price based on the parcel weight, with an adjustment in euros or as a percentage.
* Network hidden when the parcel is too heavy; adjustable packaging weight.
* Last pickup point remembered for logged-in customers.
* Parcel tracking in the “order completed” email and in My Account.
* “Ship with Expédie Malin” button on the order page.
* English source texts with French translation.

= 1.1.0 =
* Six networks: Mondial Relay, Colissimo, Chronopost Chrono Relais and Shop2Shop, UPS Access Point, Colis Privé.

== Upgrade Notice ==

= 1.3.0 =
New name and one-click connection to Expédie Malin.
