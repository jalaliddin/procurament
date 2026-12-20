import common from './common';
import modules from './modules';
import planning from './planning';
import warehouse from './warehouse';
import requests from './requests';
import procurement from './procurement';
import reports from './reports';

export default { ...common, ...modules, ...planning, ...warehouse, ...requests, ...procurement, ...reports };
