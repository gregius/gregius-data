/**
 * Logs Store - Resolvers
 *
 * Resolvers handle async data fetching for selectors
 */

import { setLogs, setStats, setSettings, setLoading, setError } from './actions';

// Resolver for getLogs selector
export function * getLogs( filters = {} ) {
	// Get current state
	const currentLogs = yield {
		type: 'SELECT',
		storeName: 'gregius-data/logs',
		selectorName: 'getLogs'
	};

	// Only fetch if not already loaded or filters changed
	if ( ! currentLogs || currentLogs.length === 0) {
		yield setLoading( true );

		try {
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
			} else {
				throw new Error( response.message || 'Failed to fetch logs' );
			}
		} catch (error) {
			yield setError( error.message );
		} finally {
			yield setLoading( false );
		}
	}
}

// Resolver for getStats selector
export function * getStats() {
	// Get current state
	const currentStats = yield {
		type: 'SELECT',
		storeName: 'gregius-data/logs',
		selectorName: 'getStats'
	};

	// Only fetch if not already loaded
	if ( ! currentStats || Object.keys( currentStats ).length === 0) {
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
}

// Resolver for getSettings selector
export function * getSettings() {
	// Get current state
	const currentSettings = yield {
		type: 'SELECT',
		storeName: 'gregius-data/logs',
		selectorName: 'getSettings'
	};

	// Only fetch if not already loaded
	if ( ! currentSettings || Object.keys( currentSettings ).length === 0) {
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
}
