// Read data from PHP
const labels = window.weeklyLabels;
const values = window.weeklyValues;

// Format labels to show like “25 Nov”
const formattedLabels = labels.map(d => {
    const date = new Date(d);
    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' });
});

// DRAW THE CHART
const ctx = document.getElementById('weeklyChart').getContext('2d');

new Chart(ctx, {
    type: 'line',
    data: {
        labels: formattedLabels,
        datasets: [{
            label: 'Weekly Expenses',
            data: values,
            borderColor: '#667eea',
            backgroundColor: 'rgba(102, 126, 234, 0.3)',
            borderWidth: 3,
            pointRadius: 5,
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { color: '#333' }
            },
            x: {
                ticks: { color: '#333' }
            }
        }
    }
});