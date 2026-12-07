<?php

    session_start();

    // Fetch any pending alerts, then immediately clear them from memory 
    // so they don't persist on a manual page refresh
    $error_message = $_SESSION['auth_error'] ?? null;
    $success_message = $_SESSION['auth_success'] ?? null;
    unset($_SESSION['auth_error'], $_SESSION['auth_success']);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HEXGRID // v.FOUNDRY - AUTHENTICATION</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .tab-button {
            background: none;
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--frame-grey, #888);
            padding: 8px 16px;
            font-family: monospace;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .tab-button.exit-button {
            color: #ff4d4d;
            border-color: rgba(255, 77, 77, 0.4);
            background: rgba(255, 0, 0, 0.05);
        }
        .tab-button.exit-button:hover {
            color: #ff1a1a;
            border-color: #ff4d4d;
            background: rgba(255, 0, 0, 0.15);
            box-shadow: 0 0 12px rgba(255, 77, 77, 0.3);
        }
    </style>
</head>
<body>

    <div class="outer-frame">
        <div style="font-size: 0.65rem; color: var(--accent-green); margin-bottom: 15px; letter-spacing: 1px;">
            GLYPH REGISTRY // v.FOUNDRY
            <br>
            <span style="color: #eee;">AWAITING OPERATOR CREDENTIALS...</span>
        </div>

        <?php if ($error_message): ?>
            <div class="terminal-input-alert" style="padding: 10px; font-size: 0.75rem; margin-bottom: 15px; font-family: 'Courier New', monospace; text-align: center;">
                CRITICAL_EXCEPTION // <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($success_message || isset($_GET['status'])): ?>
            <div style="border: 1px solid var(--accent-green); background: rgba(66, 244, 133, 0.08); color: var(--accent-green); padding: 10px; font-size: 0.75rem; margin-bottom: 15px; font-family: 'Courier New', monospace; text-align: center; box-shadow: 0 0 10px rgba(66, 244, 133, 0.2) inset;">
                SYSTEM_NOTICE // <?php echo htmlspecialchars($success_message ?? 'IDENTITY_SUCCESSFULLY_INITIALIZED'); ?>
            </div>
        <?php endif; ?>        

        <div class="duel-stage">
            
            <div class="player-box">
                <div class="pane-title">SECURE_LOG_IN</div>
                
                <?php
                $relay_return = $_GET['return'] ?? ($_SESSION['hxgrd_return_to'] ?? '');
                if (
                    !is_string($relay_return) ||
                    $relay_return === '' ||
                    str_starts_with($relay_return, 'http://') ||
                    str_starts_with($relay_return, 'https://') ||
                    str_starts_with($relay_return, '//') ||
                    str_contains($relay_return, "\r") ||
                    str_contains($relay_return, "\n")
                ) {
                    $relay_return = '';
                }
                ?>
                <form action="php/hxgrd_auth.php" method="POST" class="registration-form" style="display: flex; flex-direction: column; gap: 12px; margin-top: 10px;">
                    <?php if ($relay_return !== ''): ?>
                        <input type="hidden" name="return" value="<?php echo htmlspecialchars($relay_return, ENT_QUOTES); ?>">
                    <?php endif; ?>
                    <div class="stat-line">
                        <span>IDENTITY / EMAIL</span>
                        <input type="text" name="identifier" required placeholder="username or email">
                    </div>
                    
                    <div class="stat-line">
                        <span>SECURE_PASSKEY</span>
                        <input type="password" name="password" required placeholder="••••••••">
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 15px;">
                        <a href="php/forgot_password.php" style="font-size: 0.6rem; color: var(--text-dim); text-decoration: none; font-family: 'Courier New', monospace;">[ FORGOT_PASSWORD ]</a>
                        <button type="submit" class="start-btn pulse-green">EXECUTE_SIGN_IN</button>
                    </div>
                </form>
            </div>

            <div class="player-box">
                <div class="pane-title">INITIALIZE_NEW_OPERATOR</div>
                
                <form action="php/register_process.php" method="POST" class="registration-form" style="display: flex; flex-direction: column; gap: 12px; margin-top: 10px;">
                    <div class="stat-line">
                        <span>CHOSEN_USERNAME</span>
                        <input type="text" name="username" required placeholder="operator_name">
                    </div>

                    <div class="stat-line">
                        <span>COMM_EMAIL</span>
                        <input type="email" name="email" required placeholder="name@domain.com">
                    </div>

                    <div class="stat-line">
                        <span>CONFIRM_EMAIL</span>
                        <input type="email" name="email_confirm" required placeholder="name@domain.com">
                    </div>
                    
                    <div class="stat-line">
                        <span>CREATE_PASSKEY</span>
                        <input type="password" name="password" required placeholder="••••••••">
                    </div>

                    <div class="stat-line">
                        <span>CONFIRM_PASSKEY</span>
                        <input type="password" name="password_confirm" required placeholder="••••••••">
                    </div>

                    <div style="display: flex; justify-content: flex-end; margin-top: 15px;">
                        <button type="submit" class="start-btn">REGISTER_IDENTITY</button>
                    </div>
                </form>
            </div>

        </div>

        <div style="margin-top:40px; margin-bottom:40px; text-align: center;">
            <button class="tab-button exit-button" onclick="window.location.href='https://lifehashes.net/';">[ BACK TO MAIN_HUB ]</button>
        </div>

        <div style="border-top: 1px solid rgba(255,255,255,0.05); padding-top: 10px; font-size: 0.55rem; color: var(--frame-grey); text-align: center;">
            ESTABLISHING SECURE CONNECTION TO DATABASE... OK // lifehashes.net
        </div>
    </div>

</body>
</html>