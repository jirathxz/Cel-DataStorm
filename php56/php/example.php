<?php
require_once __DIR__ . '/compat56.php';
/**
 * LIB-DataStorm · PHP usage example.
 * Serve with:  php -S localhost:8000   (from the project root)
 * then open:   http://localhost:8000/php/example.php
 *
 * Adjust $base if the assets live elsewhere relative to this script.
 */
require __DIR__ . '/DataStorm.php';

// Assets live one directory up from php/; this is a URL prefix, not a path.
DataStorm::$base = '../';

$flash = ['type' => 'success', 'message' => 'Profile updated successfully.'];
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <?= DataStorm::head('LIB-DataStorm · PHP example', ['css' => 'dist/datastorm.css', 'js' => 'dist/datastorm.js']) ?>
</head>
<body>
  <main class="ds-container ds-stack ds-p-6" style="max-width: 760px;">

    <?= DataStorm::sprite() ?>

    <header class="ds-flex ds-items-center ds-justify-between ds-md-stack ds-gap-3">
      <h1 class="ds-text-2xl">DataStorm <span class="ds-text-muted ds-text-base">/ PHP</span></h1>
      <?= DataStorm::button('', [
            'variant' => 'ghost',
            'size'    => 'icon',
            'class'   => 'ds-theme-toggle',
            'icon'    => DataStorm::icon('sun', ['class' => 'ds-icon-sun'])
                       . DataStorm::icon('moon', ['class' => 'ds-icon-moon']),
            'attrs'   => ['data-ds-toggle' => 'theme', 'aria-label' => 'Toggle theme'],
          ]) ?>
    </header>

    <?= DataStorm::alert(
          DataStorm::esc($flash['message']),
          ['variant' => $flash['type'], 'icon' => DataStorm::icon('check-circle', ['size' => 'lg']), 'title' => 'Success']
        ) ?>

    <div class="ds-card-grid">
      <?= DataStorm::card(
            'Rendered entirely on the server, styled by the same tokens.',
            ['title' => 'Server-side card', 'description' => 'No JavaScript required', 'elevated' => true]
          ) ?>

      <?= DataStorm::card(
            DataStorm::progress(72, ['variant' => 'success', 'showLabel' => true]),
            ['title' => 'Build progress']
          ) ?>
    </div>

    <?= DataStorm::card(
          '<div class="ds-stack">'
          . DataStorm::input(['name' => 'email', 'type' => 'email', 'label' => 'Email', 'placeholder' => 'you@example.com', 'hint' => 'We never share it.'])
          . DataStorm::select(['basic' => 'Basic', 'pro' => 'Pro', 'team' => 'Team'], ['name' => 'plan', 'label' => 'Plan', 'value' => 'pro'])
          . DataStorm::textarea(['name' => 'bio', 'label' => 'Bio', 'value' => 'Hello DataStorm'])
          . '</div>',
          ['title' => 'Form controls']
        ) ?>

    <div class="ds-cluster">
      <?= DataStorm::button('Primary', ['variant' => 'primary']) ?>
      <?= DataStorm::button('Outline', ['variant' => 'outline']) ?>
      <?= DataStorm::button('Danger', ['variant' => 'destructive', 'icon' => DataStorm::icon('alert-triangle', ['size' => 'sm'])]) ?>
      <?= DataStorm::badge('New', ['variant' => 'success']) ?>
      <?= DataStorm::badge('Beta', ['variant' => 'warning']) ?>
      <?= DataStorm::avatar('Ada Lovelace') ?>
      <?= DataStorm::avatar('Alan Turing', ['size' => 'sm']) ?>
    </div>

    <?= DataStorm::button('Open dialog', [
          'variant' => 'primary',
          'attrs'   => ['data-ds-toggle' => 'dialog', 'data-ds-target' => '#demo-dialog'],
        ]) ?>

    <?= DataStorm::dialog('demo-dialog', '<p class="ds-text-muted">This modal is emitted by <code>DataStorm::dialog()</code>.</p>', [
          'title'       => 'Server-rendered dialog',
          'description' => 'Powered by data-ds="dialog"',
          'footer'      => DataStorm::button('Cancel', ['variant' => 'ghost', 'attrs' => ['data-ds-close' => true]])
                         . DataStorm::button('Confirm', ['variant' => 'primary', 'attrs' => ['data-ds-close' => true]]),
        ]) ?>

    <?= DataStorm::toast($flash['message'], 'success', ['title' => 'Flash']) ?>
  </main>

  <script>
    // You can also fire toasts from JS after the page loads:
    // DataStorm.toast('Hello from vanilla JS', { variant: 'info' });
  </script>
</body>
</html>
