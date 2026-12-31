# Trials for Paymenter

Let people try a server before they pay, or give away small ones that are renewed by hand. By Bloxent, part of Zrzur.

<!-- cover -->
![Trials for Paymenter: a server right away, before they pay](art/cover.png)
<!-- /cover -->

- **Trials** for hours, days or weeks. At the end the server stops by itself, everything in it stays for as long as you say, then it is deleted.
- **Kept with one press.** The customer gets the bill, pays, and the server goes on where it was. The days of the trial that were left are added.
- **No surprise.** While a trial runs, Paymenter writes no bill for it, takes no credit and charges no card.
- **Servers given away.** Yours for a week, renewed with one press as long as somebody wants it. Forgotten ones make room by themselves.
- **Against abuse:** a confirmed address, one for each person (joe.b+2@gmail.com is the same as joeb@gmail.com), one for each connection, refused e-mail providers, age of the account, so many a day, so many at once.
- Your order form with its questions, without anything that costs extra.
- See how many keep their server. Give more time, or end one.
- Seven languages, and it looks like your theme. With Bloxent Roost it takes every design.

<!-- pictures -->
## In pictures

### Try it first

A server right away, without payment details.

![The page to try a server](art/page.webp)

### Keep it with one press

What runs, until when, and what it costs to keep.

![The trials of a customer](art/mine.webp)

### You decide who and how long

Days, how many at once, and how many people kept theirs.

![The list of trial offers](art/offers.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install trials` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentTrials`.
2. Turn on **Trials**. In the admin area, make an offer under *Trials → Offers*: a product, its plan, and the hours.
3. Your customers find it under *Try it*, at `/try`.

Tried with Paymenter 1.6.3. Its cron job has to run, as for Paymenter itself: trials are looked at every five minutes.

## Good to know

- Trials take from the stock of a product, and give back at the end.
- A trial cannot be made larger. Keep it first.
- E-mail addresses and connections are kept only as fingerprints made with your `APP_KEY`: connections for 30 days, addresses for a year. Say so in your privacy notice.
- Nothing stops somebody with many addresses and many connections. Set how many can run at once.
- While the extension is turned off, trials go on without an end until it is on again. When you remove it, each running trial gets its end as the date of the next payment, and Paymenter goes on with it.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
