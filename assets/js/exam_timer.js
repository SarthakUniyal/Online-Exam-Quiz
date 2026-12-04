
// Exam Countdown Timer
(function () {

    const timer = document.getElementById('examTimer');
    const form = document.getElementById('quizForm');

    // Stop if required elements are missing
    if (!timer || !form) return;

    // Get exam end timestamp from PHP
    const endTime = Number(timer.dataset.end) * 1000;

    let submitted = false;

    function updateTimer() {

        if (submitted) return;

        // Calculate remaining time
        const secondsLeft = Math.max(
            0,
            Math.floor((endTime - Date.now()) / 1000)
        );

        const minutes = Math.floor(secondsLeft / 60);
        const seconds = secondsLeft % 60;

        // Display countdown
        timer.textContent =
            String(minutes).padStart(2, '0') + ':' +
            String(seconds).padStart(2, '0');

        // Automatically submit when time expires
        if (secondsLeft <= 0) {

            submitted = true;

            // Update existing hidden input
            const submitTrigger = document.getElementById(
                'submit_exam_trigger'
            );

            if (submitTrigger) {
                submitTrigger.value = '1';
            }

            // Submit exam without confirmation
            form.submit();
        }
    }

    // Run immediately
    updateTimer();

    // Update every second
    const timerInterval = window.setInterval(function () {

        updateTimer();

        if (submitted) {
            window.clearInterval(timerInterval);
        }

    }, 1000);

})();
