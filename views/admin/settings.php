<div class="admin-page">
  <div class="admin-page__heading">
    <h1>Settings</h1>
  </div>

  <?php if ($created_coadmin): ?>
    <section class="admin-panel admin-created-admin" aria-labelledby="coadmin-created-heading">
      <h2 id="coadmin-created-heading">Co-admin account created</h2>
      <p>Share these sign-in details with <?= e($created_coadmin['name']) ?> using a secure channel. The initial password and authenticator setup are shown only on this response. Ask the co-admin to change the password after signing in. As a co-admin they can manage trader accounts, recovery requests and the audit log, but cannot add or remove administrators.</p>
      <div class="field">
        <label class="field__label" for="created-coadmin-email">Email</label>
        <input class="field__input" id="created-coadmin-email" value="<?= e($created_coadmin['email']) ?>" readonly />
      </div>
      <div class="field">
        <label class="field__label" for="created-coadmin-password">Temporary password</label>
        <input class="field__input" id="created-coadmin-password" value="<?= e($created_coadmin['password']) ?>" readonly />
      </div>
      <div class="field">
        <label class="field__label" for="created-coadmin-mfa">Authenticator setup URI</label>
        <textarea class="field__input admin-secret-uri" id="created-coadmin-mfa" rows="3" readonly><?= e($created_coadmin['provisioning_uri']) ?></textarea>
        <p class="field__hint">Add this account to an authenticator app before signing in. The URI contains the private MFA secret.</p>
      </div>
    </section>
  <?php endif; ?>

  <?php if (isset($errors['security'])): ?><div class="alert alert--error" role="alert"><?= e($errors['security']) ?></div><?php endif; ?>

  <div class="admin-settings-grid">
    <section class="admin-panel">
      <h2>Profile and email</h2>
      <p>Changing your email requires your current password and authenticator code.</p>
      <form method="post" action="<?= e(url('admin/settings/profile')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="admin-name">Name</label>
          <input class="field__input<?= isset($errors['name']) ? ' field__input--error' : '' ?>" id="admin-name" name="name" value="<?= e($admin['name']) ?>" maxlength="120" required />
          <?php if (isset($errors['name'])): ?><p class="field__error"><?= e($errors['name']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="admin-email">Email address</label>
          <input class="field__input<?= isset($errors['email']) ? ' field__input--error' : '' ?>" type="email" id="admin-email" name="email" value="<?= e($admin['email']) ?>" maxlength="190" autocomplete="email" required />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="profile-current-password">Current password</label>
          <input class="field__input" type="password" id="profile-current-password" name="current_password" autocomplete="current-password" required />
        </div>
        <div class="field">
          <label class="field__label" for="profile-code">Authenticator code</label>
          <input class="field__input" type="text" id="profile-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required />
        </div>
        <button class="btn btn--primary" type="submit">Save profile</button>
      </form>
    </section>

    <section class="admin-panel">
      <h2>Change password</h2>
      <p>Use a unique password with at least 14 characters. Your current password and authenticator code are required.</p>
      <form method="post" action="<?= e(url('admin/settings/password')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="password-current-password">Current password</label>
          <input class="field__input" type="password" id="password-current-password" name="current_password" autocomplete="current-password" required />
        </div>
        <div class="field">
          <label class="field__label" for="password-code">Authenticator code</label>
          <input class="field__input" type="text" id="password-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required />
        </div>
        <div class="field">
          <label class="field__label" for="new-password">New password</label>
          <input class="field__input<?= isset($errors['new_password']) ? ' field__input--error' : '' ?>" type="password" id="new-password" name="new_password" autocomplete="new-password" minlength="14" maxlength="200" required />
          <?php if (isset($errors['new_password'])): ?><p class="field__error"><?= e($errors['new_password']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="password-confirm">Confirm new password</label>
          <input class="field__input<?= isset($errors['password_confirm']) ? ' field__input--error' : '' ?>" type="password" id="password-confirm" name="password_confirm" autocomplete="new-password" minlength="14" maxlength="200" required />
          <?php if (isset($errors['password_confirm'])): ?><p class="field__error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>
        </div>
        <button class="btn btn--primary" type="submit">Change password</button>
      </form>
    </section>

    <section class="admin-panel">
      <h2>Roles</h2>
      <p>BizFlow has two administrator roles. Both must sign in with a password and an authenticator code, and both are recorded in the audit log.</p>
      <ul class="admin-role-list">
        <li><span class="admin-badge admin-badge--role">Owner</span> Everything a co-admin can do, plus adding, deactivating and reactivating co-admins. There is one owner.</li>
        <li><span class="admin-badge admin-badge--role">Co-admin</span> Suspends and reactivates trader accounts, sends reset codes, answers recovery requests, reads the audit log and changes their own sign-in details.</li>
        <li>No administrator can see traders' money records, phone numbers or business details, or a trader's password.</li>
      </ul>
    </section>

    <?php if ($is_owner): ?>
    <section class="admin-panel">
      <h2>Add a co-admin</h2>
      <p>The new co-admin gets a one-time password and an authenticator setup link, shown once below. They should change the password after their first sign-in.</p>
      <form method="post" action="<?= e(url('admin/settings/co-admins')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="coadmin-name">Co-admin name</label>
          <input class="field__input<?= isset($errors['name']) ? ' field__input--error' : '' ?>" id="coadmin-name" name="name" maxlength="120" required />
          <?php if (isset($errors['name'])): ?><p class="field__error"><?= e($errors['name']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="coadmin-email">Co-admin email</label>
          <input class="field__input<?= isset($errors['email']) ? ' field__input--error' : '' ?>" type="email" id="coadmin-email" name="email" maxlength="190" autocomplete="off" required />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="coadmin-current-password">Your current password</label>
          <input class="field__input" type="password" id="coadmin-current-password" name="current_password" autocomplete="current-password" required />
        </div>
        <div class="field">
          <label class="field__label" for="coadmin-code">Your authenticator code</label>
          <input class="field__input" type="text" id="coadmin-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required />
        </div>
        <button class="btn btn--primary" type="submit">Add co-admin</button>
      </form>
    </section>
    <?php endif; ?>

    <section class="admin-panel admin-settings-wide">
      <h2>Administrator accounts</h2>
      <p><?= $is_owner ? 'Deactivating a co-admin takes away their access at once. Reactivating gives it back with their existing password and authenticator.' : 'Only the owner can add or change co-admins.' ?></p>
      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead><tr><th>Administrator</th><th>Role</th><th>Status</th><th>Last sign-in</th><?php if ($is_owner): ?><th>Access</th><?php endif; ?></tr></thead>
          <tbody>
            <?php foreach ($administrators as $administrator):
              $isActive = (int) $administrator['active'] === 1;
              $isCoAdmin = ($administrator['role'] ?? 'coadmin') === 'coadmin';
            ?>
              <tr>
                <td><strong><?= e($administrator['name']) ?></strong><small><?= e($administrator['email']) ?><?= (int) $administrator['id'] === (int) $admin['id'] ? ' (you)' : '' ?></small></td>
                <td><?= $isCoAdmin ? 'Co-admin' : 'Owner' ?></td>
                <td><span class="admin-badge admin-badge--<?= $isActive ? 'active' : 'deactivated' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span></td>
                <td><?= $administrator['last_login_at'] ? e(date('M j, Y H:i', strtotime($administrator['last_login_at']))) : 'Never' ?></td>
                <?php if ($is_owner): ?><td><?php if ($isCoAdmin && $isActive): ?>
                  <form method="post" action="<?= e(url('admin/settings/co-admins/' . (int) $administrator['id'] . '/deactivate')) ?>" onsubmit="return confirm('Deactivate this co-admin? They will lose admin access immediately.');">
                    <?= csrf_field() ?><button class="btn btn--secondary btn--sm" type="submit">Deactivate</button>
                  </form>
                <?php elseif ($isCoAdmin): ?>
                  <form method="post" action="<?= e(url('admin/settings/co-admins/' . (int) $administrator['id'] . '/reactivate')) ?>" onsubmit="return confirm('Reactivate this co-admin with their existing password and authenticator?');">
                    <?= csrf_field() ?><button class="btn btn--secondary btn--sm" type="submit">Reactivate</button>
                  </form>
                <?php else: ?>—<?php endif; ?></td><?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>
