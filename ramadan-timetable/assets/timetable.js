(function () {
	'use strict';

	const DAYS = 30;
	const MAX_RESULTS = 8;
	let cityData = null;

	// "Saint" and "St." must match each other, and accents must not matter.
	const normalize = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
		.replace(/\bsaint\b/g, 'st').replace(/[^a-z0-9]+/g, ' ').trim();

	const slugOf = (name, state) => (name + '-' + state).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
		.toLowerCase().replace(/[^a-z0-9]+/g, '-');

	function loadCities(url) {
		if (!cityData) {
			cityData = fetch(url).then((response) => {
				if (!response.ok) {
					throw new Error('City list: HTTP ' + response.status);
				}
				return response.json();
			}).then((data) => data.cities.map(([name, state, lat, lon, zone]) => ({
				label: name + ', ' + state,
				slug: slugOf(name, state),
				search: normalize(name + ' ' + state),
				lat, lon,
				zone: data.zones[zone],
			}))).catch((error) => {
				cityData = null;
				throw error;
			});
		}
		return cityData;
	}

	function findCities(cities, query) {
		const text = normalize(query);
		if (!text) {
			return [];
		}
		// The list is sorted by population, so the largest match comes first.
		const starts = [];
		const contains = [];
		for (const city of cities) {
			if (city.search.startsWith(text)) {
				starts.push(city);
				if (starts.length === MAX_RESULTS) {
					break;
				}
			} else if (contains.length < MAX_RESULTS && city.search.includes(' ' + text)) {
				contains.push(city);
			}
		}
		return starts.concat(contains).slice(0, MAX_RESULTS);
	}

	function parameters(method, madhab) {
		const methods = {
			karachi: 'Karachi',
			moonsighting: 'MoonsightingCommittee',
			isna: 'NorthAmerica',
		};
		const params = window.adhan.CalculationMethod[methods[method]]();
		params.madhab = madhab === 'shafi' ? window.adhan.Madhab.Shafi : window.adhan.Madhab.Hanafi;
		params.rounding = window.adhan.Rounding.None;
		return params;
	}

	// Round towards caution: suhoor and sunrise down, every other time up.
	function roundMinute(time, up) {
		const minute = 60000;
		return new Date((up ? Math.ceil(time.getTime() / minute) : Math.floor(time.getTime() / minute)) * minute);
	}

	function buildRows(city, start, method, madhab) {
		const place = new window.adhan.Coordinates(city.lat, city.lon);
		const params = parameters(method, madhab);
		const clock = new Intl.DateTimeFormat('en-US', { timeZone: city.zone, hour: 'numeric', minute: '2-digit' });
		const show = (time, up) => (Number.isNaN(time.getTime()) ? '—' : clock.format(roundMinute(time, up)).replace(/\s?[AP]M/, ''));
		const rows = [];
		for (let i = 0; i < DAYS; i++) {
			const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i, 12);
			const t = new window.adhan.PrayerTimes(place, date, params);
			rows.push([
				String(i + 1),
				date.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }),
				show(t.fajr, false), show(t.sunrise, false), show(t.dhuhr, true),
				show(t.asr, true), show(t.maghrib, true), show(t.isha, true),
			]);
		}
		return rows;
	}

	function init(app) {
		const $ = (selector) => app.querySelector(selector);
		const input = $('.rt-city');
		const list = $('.rt-list');
		const status = $('.rt-status');
		const startSelect = $('.rt-start');
		const methodSelect = $('.rt-method');
		const madhabSelect = $('.rt-madhab');
		const query = new URLSearchParams(window.location.search);
		let city = null;
		let results = [];
		let active = -1;
		let logoUrl = '';

		const [year, month, day] = app.dataset.start.split('-').map(Number);
		const dateFor = (offset) => new Date(year, month - 1, day + offset, 12);
		[-1, 0, 1].forEach((offset) => {
			const text = dateFor(offset).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
			startSelect.add(new Option(offset === 0 ? text + ' (expected)' : text, String(offset), offset === 0, offset === 0));
		});

		const choose = (select, value) => {
			if (value !== null && [...select.options].some((option) => option.value === value)) {
				select.value = value;
			}
		};
		choose(startSelect, query.get('rt_start'));
		choose(methodSelect, query.get('rt_method'));
		choose(madhabSelect, query.get('rt_asr'));

		const failed = () => {
			status.textContent = 'The city list did not load. Please check your connection and try again.';
		};

		function closeList() {
			list.hidden = true;
			active = -1;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		}

		function setActive(index) {
			active = index;
			[...list.children].forEach((item, i) => item.setAttribute('aria-selected', String(i === index)));
			input.setAttribute('aria-activedescendant', list.children[index].id);
		}

		function showList() {
			list.replaceChildren(...results.map((result, i) => {
				const item = document.createElement('li');
				item.id = list.id + '-' + i;
				item.setAttribute('role', 'option');
				item.setAttribute('aria-selected', 'false');
				item.textContent = result.label;
				// mousedown runs before the input loses focus, so the click is not lost.
				item.addEventListener('mousedown', (event) => {
					event.preventDefault();
					select(result);
				});
				return item;
			}));
			active = -1;
			input.removeAttribute('aria-activedescendant');
			list.hidden = results.length === 0;
			input.setAttribute('aria-expanded', String(results.length > 0));
		}

		function select(result) {
			city = result;
			input.value = result.label;
			closeList();
			render();
		}

		function link() {
			const url = new URL(window.location.href);
			url.searchParams.set('rt_city', city.slug);
			url.searchParams.set('rt_start', startSelect.value);
			url.searchParams.set('rt_method', methodSelect.value);
			url.searchParams.set('rt_asr', madhabSelect.value);
			url.hash = '';
			return url.toString();
		}

		function render() {
			if (!city) {
				return;
			}
			const start = dateFor(Number(startSelect.value));
			const rows = buildRows(city, start, methodSelect.value, madhabSelect.value);
			$('.rt-table tbody').replaceChildren(...rows.map((cells) => {
				const row = document.createElement('tr');
				cells.forEach((text, i) => {
					const cell = document.createElement(i === 0 ? 'th' : 'td');
					if (i === 0) {
						cell.scope = 'row';
					}
					if (i === 2 || i === 6) {
						cell.className = 'rt-key';
					}
					cell.textContent = text;
					row.append(cell);
				});
				return row;
			}));
			$('.rt-title').textContent = 'Ramadan ' + start.getFullYear() + ' timetable: ' + city.label;
			$('.rt-sub').textContent = 'Fajr and Isha: ' + methodSelect.selectedOptions[0].text + '. Asr: '
				+ madhabSelect.selectedOptions[0].text + '. Local time. Fajr and sunrise are AM; Asr, Maghrib and Isha are PM.';
			$('.rt-sheet').hidden = false;
			$('.rt-actions').hidden = false;
			status.textContent = 'Showing times for ' + city.label + '.';
		}

		function renderMasjid() {
			const name = $('.rt-name').value.trim();
			const notes = $('.rt-notes').value.trim().split('\n').slice(0, 4).join('\n');
			$('.rt-sheet-name').textContent = name;
			$('.rt-sheet-name').hidden = !name;
			$('.rt-sheet-notes').textContent = notes;
			$('.rt-sheet-notes').hidden = !notes;
		}

		input.addEventListener('focus', () => loadCities(app.dataset.cities).catch(failed));
		input.addEventListener('input', () => {
			loadCities(app.dataset.cities).then((cities) => {
				results = findCities(cities, input.value);
				showList();
				status.textContent = input.value.trim() && !results.length ? 'No city found. Check the spelling, or try the nearest larger city.' : '';
			}).catch(failed);
		});
		input.addEventListener('keydown', (event) => {
			if (event.key === 'Escape') {
				closeList();
			} else if (list.hidden || !results.length) {
				return;
			} else if (event.key === 'ArrowDown') {
				event.preventDefault();
				setActive((active + 1) % results.length);
			} else if (event.key === 'ArrowUp') {
				event.preventDefault();
				setActive((active <= 0 ? results.length : active) - 1);
			} else if (event.key === 'Enter') {
				event.preventDefault();
				select(results[Math.max(active, 0)]);
			}
		});
		input.addEventListener('blur', () => {
			closeList();
			// The box must always name the city whose times are on the page.
			if (city) {
				input.value = city.label;
			}
		});

		[startSelect, methodSelect, madhabSelect].forEach((element) => element.addEventListener('change', render));
		[$('.rt-name'), $('.rt-notes')].forEach((element) => element.addEventListener('input', renderMasjid));

		$('.rt-logo').addEventListener('change', (event) => {
			const file = event.target.files[0];
			const image = $('.rt-sheet-logo');
			if (logoUrl) {
				URL.revokeObjectURL(logoUrl);
			}
			logoUrl = file && /^image\/(png|jpeg|webp)$/.test(file.type) ? URL.createObjectURL(file) : '';
			image.hidden = !logoUrl;
			if (logoUrl) {
				image.src = logoUrl;
			} else {
				image.removeAttribute('src');
			}
		});

		$('.rt-print').addEventListener('click', () => {
			// Printing a copy at the end of the body avoids blank pages from the theme.
			const root = document.createElement('div');
			root.className = 'rt-app rt-print-root';
			root.append($('.rt-sheet').cloneNode(true));
			document.body.append(root);
			document.body.classList.add('rt-printing');
			window.addEventListener('afterprint', () => {
				document.body.classList.remove('rt-printing');
				root.remove();
			}, { once: true });
			const logo = root.querySelector('img[src]');
			(logo ? logo.decode().catch(() => {}) : Promise.resolve()).then(() => window.print());
		});

		$('.rt-copy').addEventListener('click', () => {
			const url = link();
			const fallback = () => window.prompt('Copy this link:', url);
			if (navigator.clipboard) {
				navigator.clipboard.writeText(url).then(() => {
					status.textContent = 'Link copied.';
				}, fallback);
			} else {
				fallback();
			}
		});

		const wanted = query.get('rt_city') || app.dataset.city;
		if (wanted) {
			loadCities(app.dataset.cities).then((cities) => {
				const match = cities.find((item) => item.slug === wanted);
				if (match) {
					select(match);
				} else {
					status.textContent = 'That city was not found. Please search for it.';
				}
			}).catch(failed);
		}
	}

	const boot = () => document.querySelectorAll('.rt-app').forEach(init);
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
}());
