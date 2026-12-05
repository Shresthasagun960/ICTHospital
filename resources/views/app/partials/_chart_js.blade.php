<script src="{{ asset('js/Chart.min.js') }}"></script>
<script>
    window.ihChart = function (id, type, labels, datasets, options) {
        var el = document.getElementById(id);
        if (!el || typeof Chart === 'undefined') { return null; }
        var palette = ['#0f766e', '#2563eb', '#d97706', '#7c3aed', '#dc2626', '#0891b2', '#65a30d', '#db2777'];
        datasets = datasets.map(function (d, i) {
            var colour = d.colour || palette[i % palette.length];
            var base = { label: d.label, data: d.data };
            if (type === 'line') {
                base.borderColor = colour; base.backgroundColor = 'rgba(20,184,166,0.10)'; base.pointBackgroundColor = colour; base.borderWidth = 2; base.fill = d.fill !== false; base.tension = 0.25;
            } else if (type === 'doughnut' || type === 'pie') {
                base.backgroundColor = d.colours || palette; base.borderWidth = 1;
            } else {
                base.backgroundColor = d.colours || colour; base.borderWidth = 0;
            }
            return base;
        });
        if (type !== 'doughnut' && type !== 'pie' && labels.length > 14) {
            var step = Math.ceil(labels.length / 10);
            labels = labels.map(function (l, i) { return (i % step === 0 || i === labels.length - 1) ? l : ''; });
        }
        var opts = { responsive: true, maintainAspectRatio: false, legend: { display: datasets.length > 1 || type === 'doughnut' } };
        if (type !== 'doughnut' && type !== 'pie') {
            opts.scales = { yAxes: [{ ticks: { beginAtZero: true } }], xAxes: [{ ticks: { autoSkip: true, maxRotation: 0 } }] };
        }
        for (var k in (options || {})) { opts[k] = options[k]; }
        return new Chart(el.getContext('2d'), { type: type, data: { labels: labels, datasets: datasets }, options: opts });
    };
</script>
