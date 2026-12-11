module.exports = {
    content: ['./*.php', './{admin,ai,api,includes,play,q,student}/**/*.php', './engine/**/*.js'],
    // Legacy mode buttons construct these colours at runtime.
    safelist: ['blue','purple','orange','green'].flatMap(color => [
        `bg-${color}-500`, `border-${color}-600`, `hover:border-${color}-400`
    ]),
    theme: {extend: {
        fontFamily: {display:['"Plus Jakarta Sans"','Inter','system-ui','sans-serif']},
        colors: {
            sand: {50:'#FAF9F6',100:'#F4F1EA',200:'#E7E2D6',300:'#D5CEC0'},
            pine: {50:'#EFF6F4',100:'#D7EAE5',200:'#D7EAE5',600:'#1D5B4E',700:'#16483D',800:'#10362E'},
        },
    }},
    plugins: []
};
