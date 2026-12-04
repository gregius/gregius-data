/**
 * Logs Store - Actions
 *
 * Action creators for logs store
 */

export const setLogs = (logs) => ({
	type: 'SET_LOGS',
	logs,
});

export const setPagination = (pagination) => ({
	type: 'SET_PAGINATION',
	pagination,
});

export const setStats = (stats) => ({
	type: 'SET_STATS',
	stats,
});

export const setSettings = (settings) => ({
	type: 'SET_SETTINGS',
	settings,
});

export const setLoading = (isLoading) => ({
	type: 'SET_LOADING',
	isLoading,
});

export const setError = (error) => ({
	type: 'SET_ERROR',
	error,
});

export const setAutoRefresh = (autoRefresh) => ({
	type: 'SET_AUTO_REFRESH',
	autoRefresh,
});

export const setFilters = (filters) => ({
	type: 'SET_FILTERS',
	filters,
});

// Async action for fetching logs
export function * fetchLogs( filters = {} ) {
	yield setLoading( true );
	yield setError( null );

	try {
		// Build query parameters
		const params = new URLSearchParams();

		if (filters.page) {
			params.append( 'page', filters.page );
		}
		if (filters.per_page) {
			params.append( 'per_page', filters.per_page );
		}
		if (filters.level) {
			params.append( 'level', filters.level );
		}
		if (filters.component) {
			params.append( 'component', filters.component );
		}
		if (filters.connection_id) {
			params.append( 'connection_id', filters.connection_id );
		}
		if (filters.search) {
			params.append( 'search', filters.search );
		}
		if (filters.date_from) {
			params.append( 'date_from', filters.date_from );
		}
		if (filters.date_to) {
			params.append( 'date_to', filters.date_to );
		}
		if (filters.orderby) {
			params.append( 'orderby', filters.orderby );
		}
		if (filters.order) {
			params.append( 'order', filters.order );
		}

		const path = `/gregius-data/v1/logs${params.toString() ? '?' + params.toString() : ''}`;

		const response = yield {
			type: 'API_FETCH',
			request: {
				path,
				method: 'GET',
			}
		};

		if (response.success) {
			yield setLogs( response.data.logs || [] );
			yield setPagination(
				{
					page: response.data.page || 1,
					perPage: response.data.per_page || 50,
					totalPages: response.data.total_pages || 1,
					totalItems: response.data.total_items || 0,
				}
			);
		} else {
			throw new Error( response.message || 'Failed to fetch logs' );
		}
	} catch (error) {
		yield setError( error.message );
		yield setLogs( [] );
		yield setPagination(
			{
				page: 1,
				perPage: 50,
				totalPages: 0,
				totalItems: 0,
			}
		);
	} finally {
		yield setLoading( false );
	}
}

// Async action for fetching stats
export function * fetchStats() {
	try {
		const response = yield {
			type: 'API_FETCH',
			request: {
				path: '/gregius-data/v1/logs/stats',
				method: 'GET',
			}
		};

		if (response.success) {
			yield setStats( response.data || {} );
		} else {
			throw new Error( response.message || 'Failed to fetch stats' );
		}
	} catch (error) {
		yield setError( error.message );
	}
}

// Async action for fetching settings
export function * fetchSettings() {
	try {
		const response = yield {
			type: 'API_FETCH',
			request: {
				path: '/gregius-data/v1/logs/settings',
				method: 'GET',
			}
		};

		if (response.success) {
			yield setSettings( response.data || {} );
		} else {
			throw new Error( response.message || 'Failed to fetch settings' );
		}
	} catch (error) {
		yield setError( error.message );
	}
}

// Async action for updating settings
export function * updateSettings( updates ) {
	try {
		const response = yield {
			type: 'API_FETCH',
			request: {
				path: '/gregius-data/v1/logs/settings',
				method: 'POST',
				data: updates,
			}
		};

		if (response.success) {
			yield setSettings( response.data || {} );
			return response.data;
		} else {
			throw new Error( response.message || 'Failed to update settings' );
		}
	} catch (error) {
		yield setError( error.message );
		throw error;
	}
}

// Async action for purging logs
export function * purgeLogs( days = 30 ) {
	try {
		const response = yield {
			type: 'API_FETCH',
			request: {
				path: `/gregius-data/v1/logs/purge?days=${days}`,
				method: 'DELETE',
			}
		};

		if (response.success) {
			return response.data;
		} else {
			throw new Error( response.message || 'Failed to purge logs' );
		}
	} catch (error) {
		yield setError( error.message );
		throw error;
	}
}

// Async action for exporting logs
export function * exportLogs( filters = {}, format = 'csv' ) {
	try {
		const params = new URLSearchParams( { format } );

		if (filters.level) {
			params.append( 'level', filters.level );
		}
		if (filters.component) {
			params.append( 'component', filters.component );
		}
		if (filters.connection_id) {
			params.append( 'connection_id', filters.connection_id );
		}
		if (filters.search) {
			params.append( 'search', filters.search );
		}
		if (filters.date_from) {
			params.append( 'date_from', filters.date_from );
		}
		if (filters.date_to) {
			params.append( 'date_to', filters.date_to );
		}

		const response = yield {
			type: 'API_FETCH',
			request: {
				path: `/gregius-data/v1/logs/export?${params.toString()}`,
				method: 'GET',
				parse: false, // Don't parse as JSON
			}
		};

		return response;
	} catch (error) {
		yield setError( error.message );
		throw error;
	}
}
