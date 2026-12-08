=== God Does Not Play Dice ===
Contributors: jorbin
Tags: random, redirect, posts
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Rules for which posts the random content redirect, such as example.com/random/, may select.

== Description ==

WordPress 7.2 redirects requests such as example.com/random/ to a randomly selected post. God Does Not Play Dice lets you decide which posts that redirect may select.

Rules are managed on the Settings > Random screen. Each rule either excludes the posts it matches or limits the selection to them, and a post must satisfy every rule to be selected. Rules can match posts by:

* Category, tag or another taxonomy term.
* Post type.
* Individual post.
* Author.
* Publication date, either fixed or relative to today.
* Custom field.

The same screen can turn random content redirects off altogether.

== Source Code ==

The script of the settings screen in the `build` directory is compiled and minified. The source code, along with the tools to build it and automated tests, are available at [https://github.com/aaronjorbin/god-does-not-play-dice](https://github.com/aaronjorbin/god-does-not-play-dice).

To build the plugin from its source, run `npm install` and then `npm run build`.

== Changelog ==

= 1.0.1 =
* Add documentation about source code.

= 1.0.0 =

* Initial release.
