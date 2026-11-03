<?php /** Terms and Conditions agreed to at sign-up: intended use, data protection and privacy, in plain English. */ ?>
<section class="section">
  <div class="container narrow privacy terms">
    <h1 class="privacy__title">Terms and Conditions</h1>
    <p class="privacy__small terms__updated">Last updated: <?= e(date('j F Y', strtotime(\App\Models\User::TERMS_VERSION))) ?></p>
    <p class="privacy__lead">
      These terms explain what BizFlow is for, how your information is used,
      and how it is protected. You agree to them when you tick the box on the
      sign-up page. Please read them before you create an account.
    </p>

    <div class="privacy__promise">
      <strong>In short:</strong> BizFlow is a record book for your mobile money business.
      Your records belong to you. We use your information only to run your account,
      we protect it, we never sell it, and you can delete your account at any time.
      We will never ask for your mobile money PIN.
    </div>

    <nav class="terms__toc" aria-label="On this page">
      <p class="terms__toc-title">On this page</p>
      <ol>
        <li><a href="#use">Intended use of BizFlow</a></li>
        <li><a href="#data">What information we collect and why</a></li>
        <li><a href="#protect">How your data is protected</a></li>
        <li><a href="#privacy">Privacy and sharing</a></li>
        <li><a href="#rights">Your rights over your data</a></li>
        <li><a href="#duties">Your responsibilities</a></li>
        <li><a href="#limits">Limits of the service</a></li>
        <li><a href="#changes">Changes, ending your account and contact</a></li>
      </ol>
    </nav>

    <h2 id="use">1. Intended use of BizFlow</h2>
    <ul>
      <li>BizFlow helps small traders and mobile money agents in Zambia <strong>record their business transactions</strong>, see their income, costs and profit, make reports and statements, and get simple marketing tips.</li>
      <li>BizFlow is a <strong>record-keeping tool only</strong>. It does not hold, send, receive or withdraw money, and it does not connect to your Airtel or MTN account.</li>
      <li>You must be at least 18 years old, and the account is for you and your own business. Do not create an account in someone else's name.</li>
      <li>You agree not to use BizFlow to record or hide illegal activity, to try to reach other people's accounts, to overload or attack the service, or to upload anything that is not your own business information.</li>
    </ul>

    <h2 id="data">2. What information we collect and why</h2>
    <p>We collect only what is needed to give you your records and reports, and we use it <strong>only for that purpose</strong>.</p>
    <ul>
      <li><strong>Account details</strong> (name, email, mobile number, password, optional business name): to create your account, sign you in, and send you sign-up or password-reset codes.</li>
      <li><strong>Transactions you enter or import</strong> (date, amount, provider, business or personal, reference, note, and for imported rows the description and transaction ID): to build your dashboard, reports and statements.</li>
      <li><strong>Statement checks</strong> (period and balances of a PDF you import): to show whether BizFlow's figures match your statement.</li>
      <li><strong>Security records</strong> (failed sign-in attempts and codes sent, kept for one day): to stop password guessing and code flooding.</li>
      <li><strong>Agreement record</strong> (the date you accepted these terms and which version): to show that you agreed.</li>
    </ul>
    <p>We do not use your information for advertising, profiling or credit scoring, and we do not read your SMS messages.</p>

    <h2 id="protect">3. How your data is protected</h2>
    <ul>
      <li><strong>Passwords are hashed</strong> (scrambled one way) before they are saved. Nobody, including BizFlow staff, can read your password.</li>
      <li><strong>Encrypted connection:</strong> when the address starts with https:// and shows a padlock, everything between your device and BizFlow is encrypted.</li>
      <li><strong>Your records are private to your account.</strong> Every page checks who is signed in, so other traders can never see your records.</li>
      <li><strong>Sign-in protection:</strong> after 5 wrong passwords in 15 minutes, sign-in to that account is paused for 15 minutes. Sign-up and reset codes expire after 10 minutes.</li>
      <li><strong>Form protection:</strong> every form carries a security token so other websites cannot act on your account.</li>
      <li><strong>Files stay on your device:</strong> PDF statements and screenshots you import are read on your own phone or computer. The files are never uploaded; only the rows you choose to save are sent.</li>
      <li>The people who run the BizFlow server can reach the database to keep it working and backed up. They must not look at your records except to fix a problem.</li>
    </ul>

    <h2 id="privacy">4. Privacy and sharing</h2>
    <ul>
      <li><strong>We do not sell, rent or trade your information</strong>, and we do not show adverts.</li>
      <li>We share information with only two outside services, and only to send you a code: Google (Gmail) for codes by email, and Bluepeak SMS for codes by text. They receive your email address or mobile number and the code, never your transactions, balance or password.</li>
      <li>Your reports leave BizFlow only when <strong>you</strong> download, print or share them, for example with a bank.</li>
      <li>We would give information to authorities only if Zambian law requires it, and only what is required.</li>
      <li>BizFlow uses one cookie, to keep you signed in. We do not track you on other websites.</li>
      <li>Full details are in our <a href="<?= e(url('privacy')) ?>">Privacy Notice</a>, which forms part of these terms.</li>
    </ul>

    <h2 id="rights">5. Your rights over your data</h2>
    <p>BizFlow aims to handle personal information in line with Zambia's Data Protection Act No. 3 of 2021. You have the right to:</p>
    <ul>
      <li><strong>See</strong> your information: everything we keep about your business is shown in your dashboard, transactions, reports and profile.</li>
      <li><strong>Correct</strong> it: change your name, number and business name on your Profile page, and edit any transaction.</li>
      <li><strong>Take it with you:</strong> download your reports and statements as PDF.</li>
      <li><strong>Delete</strong> it: delete any transaction, or delete your whole account from the Profile page. This permanently removes your account and all your transactions.</li>
      <li><strong>Ask questions or complain</strong> about how your data is handled, by contacting us (below).</li>
    </ul>

    <h2 id="duties">6. Your responsibilities</h2>
    <ul>
      <li>Keep your password secret and sign out on shared phones. You are responsible for what is done with your account.</li>
      <li>Enter information that is true and your own.</li>
      <li>Imported rows can include your customers' and suppliers' names and phone numbers. Use them only for your own records, and delete rows you do not want kept.</li>
      <li>Tell us quickly if you think someone else has used your account.</li>
    </ul>

    <h2 id="limits">7. Limits of the service</h2>
    <ul>
      <li>Reports, fees and profit figures are worked out from what you enter or import. Please check them against your mobile money statements; BizFlow is not a substitute for an accountant or for official tax advice.</li>
      <li>We work to keep BizFlow running and your data safe, but we cannot promise it will always be available or free of errors. To the extent the law allows, BizFlow is not responsible for losses that come from wrong entries, from someone using your password, or from the service being unavailable.</li>
    </ul>

    <h2 id="changes">8. Changes, ending your account and contact</h2>
    <ul>
      <li>If we change these terms, we will update the date at the top of this page and tell you in BizFlow before the changes affect you.</li>
      <li>You can stop using BizFlow and delete your account at any time. We may suspend an account that breaks these terms or puts other users at risk.</li>
      <li>These terms are governed by the laws of the Republic of Zambia.</li>
      <li>Questions about these terms or your data: <a href="mailto:josephchisanga72@gmail.com">josephchisanga72@gmail.com</a>.</li>
    </ul>

    <p>
      <?php if (\App\Auth::check()): ?>
        <a class="btn btn--primary" href="<?= e(url('dashboard')) ?>">Back to BizFlow</a>
      <?php else: ?>
        <a class="btn btn--primary" href="<?= e(url('register')) ?>">Create an account</a>
        <a class="btn btn--ghost" href="<?= e(url('login')) ?>">Sign in</a>
      <?php endif; ?>
    </p>
  </div>
</section>
