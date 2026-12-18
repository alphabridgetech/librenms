{{-- Telequill alert sound: plays a sound for new alerts (toggle with the #soundToggle button).
     Pushed onto the 'scripts' stack of LibreNMS' layouts/librenmsv1 by TelequillViewServiceProvider,
     so the LibreNMS layout itself is not edited. --}}
<audio id="okSound" preload="auto">
    <source src="{{ asset('sounds/ok.mp3') }}" type="audio/mpeg">
</audio>

<audio id="warningSound" preload="auto">
    <source src="{{ asset('sounds/warning.mp3') }}" type="audio/mpeg">
</audio>

<audio id="criticalSound" preload="auto">
    <source src="{{ asset('sounds/critical.mp3') }}" type="audio/mpeg">
</audio>

<script>
    let currentSound = null;
    let shownAlerts = new Set();
    let audioUnlocked = false;

    let soundEnabled = localStorage.getItem("alertSound") === "on";

    document.addEventListener("DOMContentLoaded", function() {

        updateSoundButton();

        const btn = document.getElementById("soundToggle");

        if (btn) {
            btn.addEventListener("click", function() {

                soundEnabled = !soundEnabled;

                localStorage.setItem("alertSound", soundEnabled ? "on" : "off");

                if (!soundEnabled) {
                    stopAlertSound(); // immediate mute
                }

                updateSoundButton();

            });
        }

    });



    /* --------------------------------
       Unlock browser audio
    -------------------------------- */

    document.addEventListener("click", function() {

        if (!audioUnlocked) {

            let sounds = [
                document.getElementById("okSound"),
                document.getElementById("warningSound"),
                document.getElementById("criticalSound")
            ];

            sounds.forEach(function(s) {

                if (s) {
                    s.play().then(() => {
                        s.pause();
                        s.currentTime = 0;
                    }).catch(() => {});
                }

            });

            audioUnlocked = true;
        }

    });



    /* --------------------------------
       Update Button
    -------------------------------- */

    function updateSoundButton() {

        const btn = document.getElementById("soundToggle");

        if (!btn) return;

        if (soundEnabled) {
            btn.innerHTML = "🔊 ON";
        } else {
            btn.innerHTML = "🔇 Mute";
        }

    }



    /* --------------------------------
       Play Sound
    -------------------------------- */

    function playAlertSound(type) {

        if (!soundEnabled) return;

        stopAlertSound();

        if (type === "ok") {
            currentSound = document.getElementById("okSound");
        }

        if (type === "warning") {
            currentSound = document.getElementById("warningSound");
        }

        if (type === "critical") {
            currentSound = document.getElementById("criticalSound");
        }

        if (currentSound) {

            currentSound.volume = 1.0;
            currentSound.currentTime = 0;

            currentSound.play().catch(function(e) {
                console.log("Sound blocked:", e);
            });

        }

    }



    /* --------------------------------
       Stop Sound
    -------------------------------- */

    function stopAlertSound() {

        if (currentSound) {

            currentSound.pause();
            currentSound.currentTime = 0;

            currentSound = null;

        }

    }



    /* --------------------------------
       Show Notification
    -------------------------------- */

    function showAlertNotification(type, message,url) {

        if (!soundEnabled) return;

        playAlertSound(type);

        toastr.options = {

            closeButton: true,
            progressBar: true,
            positionClass: "toast-top-right",
            timeOut: 0,
            extendedTimeOut: 0,
            preventDuplicates: true,
            onclick: function () {
                window.open(url, "_blank");
            },
            onHidden: function() {
                stopAlertSound();
            }

        };

        if (type === "ok") {
            toastr.success(message, "OK Alert");
        }

        if (type === "warning") {
            toastr.warning(message, "Warning Alert");
        }

        if (type === "critical") {
            toastr.error(message, "Critical Alert");
        }

    }



    /* --------------------------------
       Fetch Alerts
    -------------------------------- */

    @auth
    setInterval(function() {

        $.get(window.location.origin + "/ajax/alerts-api", function(data) {

            if (!data.alerts) return;

            data.alerts.forEach(function(alert) {

                if (shownAlerts.has(alert.id)) {
                    return;
                }

                shownAlerts.add(alert.id);

                let type = "warning";

                if (alert.severity === "critical") {
                    type = "critical";
                }

                if (alert.severity === "ok") {
                    type = "ok";
                }

                let message = alert.hostname + " : " + alert.rule_name;



                // LibreNMS alert page example
                let url = "/alerts/" + alert.id;

                showAlertNotification(type, message,url);

            });

        });

    }, 5000);

    /* --------------------------------
       Fetch Port Down Alerts
       Separate from the alerts-api poll above: that one is keyed by
       the bundled per-device alert_rules alert id, so it never fires
       again once a device already has an open alert, even if another
       port on that same device also goes down. This is keyed by each
       individual port_status_alerts row instead, so every newly-down
       port gets its own notification.
    -------------------------------- */

    let shownPortAlerts = new Set();

    setInterval(function() {

        $.get(window.location.origin + "/ajax/port-status-alerts-api", function(data) {

            if (!data.alerts) return;

            data.alerts.forEach(function(alert) {

                if (shownPortAlerts.has(alert.id)) {
                    return;
                }

                shownPortAlerts.add(alert.id);

                let message = alert.hostname + " : Port Down - " + alert.ifname;

                let url = "/alerts";

                showAlertNotification("critical", message, url);

            });

        });

    }, 5000);
    @endauth
</script>
