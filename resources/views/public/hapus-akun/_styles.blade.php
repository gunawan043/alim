<style>
    .deletion-form { display: grid; gap: 16px; margin-top: 8px; }
    .deletion-form label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; color: #00416c; }
    .deletion-form input[type=email], .deletion-form textarea {
        width: 100%; font: inherit; padding: 10px 12px; border: 1px solid #c9d4dc;
        border-radius: 8px; background: #fff; color: #1c2b36;
    }
    .deletion-form input:focus, .deletion-form textarea:focus { outline: 2px solid #005981; outline-offset: 1px; border-color: #005981; }
    .deletion-form .error { color: #b42318; font-size: 13px; margin-top: 4px; }
    .deletion-form button {
        justify-self: start; font: inherit; font-weight: 600; cursor: pointer;
        background: #00416c; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px;
    }
    .deletion-form button:hover { background: #005981; }
    .deletion-form .hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
    .notice { padding: 14px 16px; border-radius: 10px; background: #e8f3f8; border: 1px solid #b9d9e8; margin: 16px 0; }
    .steps { counter-reset: step; list-style: none; padding: 0; }
    .steps li { position: relative; padding-left: 36px; margin-bottom: 10px; }
    .steps li::before {
        counter-increment: step; content: counter(step); position: absolute; left: 0; top: 1px;
        width: 24px; height: 24px; border-radius: 50%; background: #00416c; color: #fff;
        font-size: 13px; font-weight: 600; display: grid; place-items: center;
    }
</style>
