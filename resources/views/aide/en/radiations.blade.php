<h2>Redeeming shares</h2>

<p>
    A redemption takes shares out of the account and credits the matching capital to
    the account balance. It starts from the investor's file, through the
    <code>⋯</code> menu on the account header, entry <strong>Redemption</strong>.
</p>

<p>
    The button does not appear on categories where redemption is not allowed — waqf
    shares, in particular, are not taken back.
</p>

<ol>
    <li>State the number of shares redeemed and the real date of the exit.</li>
    <li>The capital is calculated and credited to the account balance.</li>
    <li>Paying the investor is a second, separate operation.</li>
</ol>

<p class="note">
    <strong>Redeeming is not paying.</strong> The redemption puts the money on the
    balance; it stays there until a <strong>Payout</strong> takes it out.
</p>

<p>
    The <strong>Redemptions</strong> card on the dashboard compares each redemption
    with its own payouts. It names the accounts still waiting for their money, with
    the amount left to pay, and shows separately what was <strong>overpaid</strong>:
    an overpayment on one account can no longer hide a debt on another. It also shows
    what is due by the end of the month (from the planned payment month), overdue
    items included, and sums up the redemptions of the last twelve months.
    Cancelled redemptions are not counted.
</p>

<h2>Buyback by the Waqf</h2>

<p>
    Since 18/12/2026, <strong>every redeemed share is bought back by the Waqf Dolel
    Xamxam</strong>. The application does it by itself when the redemption is
    recorded, and when an estate is liquidated: a purchase of type
    <strong>Buyback by the Waqf</strong> is added to account <strong>A0107-WAQF</strong>,
    for the same number of shares and the same amount. Its number repeats the
    redemption's, prefixed with <code>RACH-</code>: <code>RAD-00064</code> gives
    <code>RACH-RAD-00064</code>.
</p>

<p>
    The buyback date is chosen on the redemption screen, under
    <strong>Buyback by the Waqf Dolel Xamxam</strong>. Each choice shows the date it
    gives:
</p>

<ul>
    <li><strong>After the redemption period</strong>: the
        redemption plus the period set on the dividends page (31 days today), never
        later than the 1st of the following month. With 31 days it is therefore always
        the 1st of the month after the redemption: redeemed on 11/11, the buyback is
        dated 01/12. The outgoing investor receives the dividend for the month of exit,
        the Waqf for the months after: no month is paid twice, none is lost.</li>
    <li><strong>On the redemption day</strong>: the Waqf counts the shares at once,
        even if the capital has not been paid. Unless the exit rule is at 0 days, the
        dividend for the month of the redemption is then paid twice, to the outgoing
        investor and to the Waqf.</li>
    <li><strong>On the payment day</strong> (default, recommended): the buyback is
        only recorded with the payment that settles the capital, and takes its date,
        but never before the end of the period. The Waqf thus only owns what it has
        paid for. Until then, the shares earn no dividend for anyone, and the history
        announces the buyback without counting it.</li>
</ul>

<p class="note">
    <strong>Decision of 02/01/2027: an immediate payment buys back the same day.</strong>
    For that, the exit rule on the dividends page must be at <strong>0 days</strong>.
    The outgoing investor then does not receive the dividend for the month of exit:
    the Waqf, which has paid and holds the shares at the end of the month, receives it
    instead. The account is settled the same day, with no last dividend to pay
    afterwards. As long as the rule stays at 31 days, the buyback waits for the 1st of
    the following month, so that this month is not paid twice.
</p>

<p>
    The choice can be changed afterwards on the redemption's <strong>Correct</strong>
    screen, as long as the dividend for the buyback month has not been distributed to
    the Waqf. A buyback cannot fall in an already distributed month either: the screen
    refuses and asks for another moment.
</p>

<p>
    Paying the investor does not change: the capital still goes to their balance, then
    is paid out. The buyback does not touch the Waqf's balance. In the redemptions
    history, each line shows its buyback and its date.
</p>

<p>
    On the Waqf's file, the purchase history shows each buyback under the type
    <strong>Buyback by the Waqf</strong>, with its <strong>origin</strong>: the
    redemption, the departing investor and their account, linked to their file. The
    type filter offers "Buyback by the Waqf" to show only those, and the search finds a
    buyback by the redemption number or the investor's name. The CSV and PDF exports,
    like the buyback's purchase certificate, carry the same origin.
</p>

<p class="note">
    <strong>The buyback follows the redemption.</strong> It cannot be cancelled on its
    own or change category: cancelling the redemption cancels it too. If the dividend
    for the buyback month has already been distributed to the Waqf, the redemption can
    no longer be cancelled either.
</p>

<h2>Paying the capital</h2>

<p>
    On the account header, <strong>Payout</strong>. The screen recognises that this is
    the capital of a redemption and says so. Enter the real means of payment — cash,
    bank transfer, Wave, Orange Money — it will appear on the receipt.
</p>

<p>
    Every payout produces a <strong>receipt</strong> in PDF, downloadable from the
    entry line, and a <strong>certificate</strong> reachable through a signed link
    that does not oblige the recipient to hold an account.
</p>

<p class="note">
    <strong>The last dividend is announced in advance.</strong> Whoever leaves
    mid-month still receives that month's dividend, but it is only known once the
    month is distributed, that is, after the exit. The redemption certificate says
    so: "the redeemed shares are still entitled to the November 2026 dividend; it
    will be credited after its distribution, then paid". Once the month is
    distributed, it gives the amount. The investor no longer learns of this dividend
    through a phone call.
</p>

<h2>Correcting or cancelling a redemption</h2>

<p>
    <strong>Correct</strong>, on the redemption's row, opens the reference, the month
    planned for payment, the supporting document and the note. The number of shares,
    the price, the date and the capital stay fixed: they reduced the following months'
    dividends and underpin the certificate.
</p>

<p>
    The same screen carries the <strong>cancellation</strong>, as long as the month's
    dividend has not been distributed <em>and</em> nothing has been paid. The shares
    return to the account, the capital credited to the balance leaves it, and the
    redemption stays readable, struck through, with its reason. To correct a number or
    a date, cancel then enter it again.
</p>

<p class="note">
    <strong>A redemption already paid cannot be cancelled.</strong> The money is gone;
    undo the payment first. The screen says so, with the amount already paid.
</p>

<h2>The redemption date and the dividend</h2>

<p>
    Shares redeemed mid-month earn that month's dividend, according to the exit rule
    set on the dividends page. That is why the <strong>real date</strong> of the
    redemption matters: entering it as the 1st of the following month would deprive
    the investor of a month that is owed to them.
</p>

<h2>Finding the history</h2>

<p>
    Each account carries the list of its redemptions, with the number, the date, the
    quantity and the means of settlement. The whole exports from
    <strong>Exports</strong>, as CSV or PDF, over a chosen period.
</p>

<p class="note">
    <strong>A redemption cannot be cancelled</strong> from the screen. If it is wrong,
    it is an adjustment entry — reserved for management — that puts the balance right,
    and the correction stays readable next to the mistake.
</p>
