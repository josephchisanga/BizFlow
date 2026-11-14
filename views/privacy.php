<?php /** "Your data and privacy", plain-English explanation for traders. */ ?>
<section class="section">
  <div class="container narrow privacy">
    <h1 class="privacy__title">Your data and privacy</h1>
    <p class="privacy__lead">
      BizFlow helps you keep records of your business money. This page explains,
      in simple words, what we keep, what we never ask for, and how your
      information is protected.
    </p>

    <div class="privacy__promise">
      <strong>We will never ask for your mobile money PIN</strong> or your Airtel /
      MTN password. BizFlow cannot move, send or withdraw your money. If anyone
      asks for your PIN in BizFlow's name, do not give it.
    </div>

    <h2>What BizFlow keeps</h2>
    <ul>
      <li><strong>Your account:</strong> your name, email, mobile number and password, and whether your email or number was confirmed with a code when you signed up. Your business name is optional.</li>
      <li><strong>The transactions you enter:</strong> date, amount, provider (Airtel or MTN), whether it is business or personal, and any reference or note you choose to add.</li>
      <li><strong>Imported transactions:</strong> when you import a statement or screenshot, each saved row keeps its description, for example "Money received from" or "Sent to" followed by the other person's <strong>name and phone number</strong>, and the transaction ID. These details belong to your customers and suppliers, so keep your account to yourself, and edit or delete a row if you do not want it kept.</li>
      <li><strong>Statement checks:</strong> when you import a PDF statement, its period, opening and closing balance, and whether BizFlow's figures matched it.</li>
      <li><strong>Failed sign-in attempts and sign-up codes sent:</strong> the email or number used and the time, kept for one day only, to stop people guessing passwords or sending too many codes.</li>
    </ul>
    <p>That is all. We keep only what is needed to give you your records and reports.</p>

    <h2>What BizFlow does not do</h2>
    <ul>
      <li>We do not connect to your Airtel or MTN account, and we do not read your SMS messages.</li>
      <li>When you upload a PDF statement or screenshots, they are read <strong>on your own phone or computer</strong>. The files themselves are never uploaded or kept; only the transactions you choose to save go to your account.</li>
      <li>We do not sell your information, and we do not show adverts. The only outside services BizFlow uses are the two below, and only to send you a code.</li>
      <li>We do not track you on other websites. BizFlow uses one cookie only, to keep you signed in.</li>
      <li>BizFlow does not connect to your WhatsApp or Facebook and does not track your posts or your customers.</li>
    </ul>

    <h2>Sign-up and password-reset codes</h2>
    <ul>
      <li><strong>By email:</strong> the code is sent from BizFlow's Gmail account (bizflow07@gmail.com), so Google handles your email address and the message.</li>
      <li><strong>By text message:</strong> the code is sent through Bluepeak SMS, a Zambian text-message service, so Bluepeak receives your mobile number and the message.</li>
      <li>These messages contain only the code and a short note. They never include your transactions, balance or password.</li>
    </ul>

    <h2>Who can see your records</h2>
    <ul>
      <li>Only you, after signing in with your email and password. Other traders can never see your records.</li>
      <li>Reports and statements are shared only when <strong>you</strong> print them or save them as PDF and give them to someone, for example a bank.</li>
      <li>The people who run the BizFlow server can reach the database to keep it working. They must not look at your records except to fix a problem.</li>
    </ul>

    <h2>How your information is protected</h2>
    <ul>
      <li><strong>Passwords are scrambled (hashed)</strong> before they are saved. Nobody, not even BizFlow staff, can read your password.</li>
      <li><strong>Secure connection:</strong> when the address starts with <strong>https://</strong> and shows a padlock, everything between your phone and BizFlow is encrypted.</li>
      <li><strong>Password guessing is blocked:</strong> after 5 wrong passwords in 15 minutes, signing in to that account is paused for 15 minutes.</li>
      <li>Every form is protected so other websites cannot send things to your account.</li>
    </ul>

    <h2>If your information is ever exposed (a data breach)</h2>
    <p>
      A data breach is when someone who should not have your information gets it,
      or it is lost or changed by mistake. If this happens, BizFlow will:
    </p>
    <ul>
      <li><strong>Stop it</strong> as quickly as possible, for example by locking affected accounts or changing passwords and keys.</li>
      <li><strong>Write it down</strong> in BizFlow's breach register: what happened, when it was found, what information was involved, and what was done.</li>
      <li><strong>Tell the Data Protection Commissioner</strong> within 24 hours of finding it, as Zambia's Data Protection Act No. 3 of 2021 requires.</li>
      <li><strong>Tell you</strong> if your account is affected: a notice in BizFlow when you next sign in, and by email or text message if your email or number is confirmed. It will say what happened, what information was involved, and what you should do.</li>
    </ul>
    <p>
      If Google (email) or Bluepeak (SMS) tells us about a breach on their side that
      involves BizFlow messages, we follow the same steps. A breach notice will
      never ask for your PIN or password. If you think someone else has used your
      account, change your password straight away and use
      <a href="<?= e(url('account-recovery')) ?>">account help</a>.
    </p>

    <h2>Using BizFlow without internet</h2>
    <p>
      If you add a transaction while offline, it is saved <strong>on your phone</strong>
      until the internet returns, then sent to your account and removed from the phone.
      When you sign out, the saved copy of the page is removed. If you share your phone,
      sign out after use.
    </p>

    <h2>Your choices</h2>
    <ul>
      <li>You can change your name, mobile number and business name on your <strong>Profile</strong> page.</li>
      <li>You can edit or delete any transaction.</li>
      <li>You can <strong>delete your account</strong> from the Profile page. This permanently removes your account and all your transactions.</li>
    </ul>

    <p class="privacy__small">
      BizFlow aims to handle personal information in line with Zambia's Data
      Protection Act No. 3 of 2021.
    </p>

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
