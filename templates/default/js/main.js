$(function() {
	// Initiate Server Time
	serverTime.init("tServerTime", "tLocalTime", "tServerDate", "tLocalDate");
	
	// Initiate Castle Siege Countdown
	if($('#cscountdown').length) {
		csTime.init();
	}
	
	// Initiate bootstrap tooltips
	if (typeof $.fn.tooltip === 'function') $('[data-toggle="tooltip"]').tooltip();
});

var csTime = {
	csDays: null,
	csHours: null,
	csMinutes: null,
	csSeconds: null,
	csTimeLeft: null,
	countdown: null,
	deadline: null,
	timer: null,
	element: null,
	visibilityBound: false,
	init: function() {
		var a = this;
		a.element = document.getElementById('cscountdown');
		if (!a.element) return;
		if (!a.visibilityBound) {
			a.visibilityBound = true;
			document.addEventListener('visibilitychange', function() { a.schedule(); });
			window.addEventListener('pagehide', function() { a.stop(); });
			window.addEventListener('pageshow', function() { a.schedule(); });
		}
		$.getJSON(baseUrl + "api/castlesiege.php", function(c) {
			var seconds = Number(c.TimeLeft);
			if (!Number.isFinite(seconds)) return;
			a.deadline = Date.now() + Math.max(0, seconds) * 1000;
			a.schedule();
		})
	},
	stop: function() {
		if (this.timer !== null) window.clearInterval(this.timer);
		this.timer = null;
	},
	schedule: function() {
		var a = this;
		a.stop();
		if (document.hidden || a.deadline === null) return;
		a.update();
		if (a.csTimeLeft > 0) a.timer = window.setInterval(function() { a.update(); }, 1000);
	},
	update: function() {
		var b = this;
		if (document.hidden || !b.element) return;
		// A deadline keeps the countdown correct after a suspended background tab.
		b.csTimeLeft = Math.max(0, Math.ceil((b.deadline - Date.now()) / 1000));
		
		if(b.csTimeLeft >= 1) {
			var days_module = b.csTimeLeft % 86400;
			b.csDays = (b.csTimeLeft-days_module)/86400;
			var hours_module = days_module % 3600;
			b.csHours = (days_module-hours_module)/3600;
			var minutes_module = hours_module % 60;
			b.csMinutes = (hours_module-minutes_module)/60;
			b.csSeconds = minutes_module;
			
			if(b.csMinutes < 10) b.csMinutes = '0' + b.csMinutes;
			if(b.csSeconds < 10) b.csSeconds = '0' + b.csSeconds;
		} else {
			b.csDays = 0;
			b.csHours = 0;
			b.csMinutes = 0;
			b.csSeconds = 0;
		}
		
		var countdown = '';
		if(b.csTimeLeft > 86400) countdown += b.csDays + "<span>d</span> ";
		if(b.csTimeLeft > 3600) countdown += b.csHours + "<span>h</span> ";
		if(b.csTimeLeft > 60) countdown += b.csMinutes + "<span>m</span> ";
		countdown += b.csSeconds + "<span>s</span>";
		
		if (b.countdown !== countdown) {
			b.element.innerHTML = countdown;
			b.countdown = countdown;
		}
		if (b.csTimeLeft === 0) b.stop();
	}
};

var serverTime = {
	weekDays: ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"],
	monthNames: ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"],
	serverDate: null,
	localDate: null,
	dateOffset: null,
	nowDate: null,
	eleServer: null,
	eleLocal: null,
	eleServerDate: null,
	eleLocalDate: null,
	timer: null,
	visibilityBound: false,
	init: function(e, c, s, l) {
		// Full-width pages do not render the server/local time widgets.
		if (![e, c, s, l].every(function(id) { return document.getElementById(id); })) return;
		var f = this;
		f.eleServer = e;
		f.eleLocal = c;
		f.eleServerDate = s;
		f.eleLocalDate = l;
		if (!f.visibilityBound) {
			f.visibilityBound = true;
			document.addEventListener('visibilitychange', function() { f.schedule(); });
			window.addEventListener('pagehide', function() { f.stop(); });
			window.addEventListener('pageshow', function() { f.schedule(); });
		}
		$.getJSON(baseUrl + "api/servertime.php", function(a) {
			f.serverDate = new Date(a.ServerTime);
			if (!Number.isFinite(f.serverDate.getTime())) return;
			f.localDate = new Date();
			f.dateOffset = f.serverDate - f.localDate;
			f.schedule();
		})
	},
	stop: function() {
		if (this.timer !== null) window.clearTimeout(this.timer);
		this.timer = null;
	},
	schedule: function() {
		var f = this;
		f.stop();
		if (document.hidden || f.dateOffset === null) return;
		f.update();
		// These clocks display minutes, so wake only at the next visible change.
		var now = Date.now();
		var localDelay = 60000 - ((now % 60000 + 60000) % 60000);
		var serverDelay = 60000 - (((now + f.dateOffset) % 60000 + 60000) % 60000);
		f.timer = window.setTimeout(function() { f.schedule(); }, Math.min(localDelay, serverDelay));
	},
	write: function(id, value) {
		var element = document.getElementById(id);
		if (element && element.textContent !== value) element.textContent = value;
	},
	update: function() {
		var b = this;
		if (document.hidden) return;
		b.nowDate = new Date();
		b.write(b.eleLocal, b.dateTimeFormat(b.nowDate));
		b.write(b.eleLocalDate, b.dateFormat(b.nowDate));
		b.nowDate.setTime(b.nowDate.getTime() + b.dateOffset);
		b.write(b.eleServer, b.dateTimeFormat(b.nowDate));
		b.write(b.eleServerDate, b.dateFormat(b.nowDate));
	},
	dateTimeFormat: function(e) {
		var c = this;
		var f = [];
		f.push(c.digit(e.getHours()));
		f.push(":");
		f.push(c.digit(e.getMinutes()));
		return f.join("")
	},
	dateFormat: function(e) {
		var c = this;
		var f = [];
		f.push(c.weekDays[e.getDay()]);
		f.push(" ");
		f.push(c.monthNames[e.getMonth()]);
		f.push(" ");
        f.push(e.getDate());
		return f.join("")
	},
	digit: function(b) {
		b = String(b);
		b = b.length == 1 ? "0" + b : b;
		return b
	}
};
